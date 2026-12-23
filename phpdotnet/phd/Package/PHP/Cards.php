<?php
namespace phpdotnet\phd;

/**
 * Collects the data php.net uses to draw OpenGraph preview images ("cards")
 * for manual pages, so it can be output as JSON files (by Package_PHP_Web).
 */
class Package_PHP_Cards {
    /** Bump when the format of a card changes in a way readers have to know about */
    public const VERSION = 1;

    /**
     * Open chunks whose cards are being collected, innermost last
     *
     * @var list<array<string, mixed>>
     */
    protected array $cards = [];

    /** @var string|null HTML of the paragraph or refpurpose being captured for the current card */
    protected ?string $purposeHtml = null;

    /** @var int Depth of nested para/simpara elements inside the captured paragraph */
    protected int $purposeDepth = 0;

    /** @var string|null HTML of the method or class synopsis being captured for the current card */
    protected ?string $synopsisHtml = null;

    /** @var int Depth of the notes, warnings, examples, etc. a card's purpose can't come from */
    protected int $excludedDepth = 0;

    /** @var bool Whether to leave the next rendered data out of the captured purpose */
    protected bool $skipPurposeData = false;

    /** @param Format $format The format rendering the pages, for its index */
    public function __construct(
        protected Format $format
    ) {}

    // Pages: Package_PHP_Web calls these as each chunk opens, renders and closes

    /** Called when a chunk opens; starts collecting its card */
    public function open(string $id): void {
        // Every card starts as a plain page; markRefentry() or markClass() may change that once the element opens
        $this->cards[] = [
            'id'   => $id,
            'kind' => 'page',
        ];
    }

    /**
     * Called when a chunk closes; finishes the innermost open card
     *
     * @return array<string, mixed>|null The card, without the fields that don't apply to the page
     */
    public function close(): ?array {
        $card = array_pop($this->cards);
        if ($card === null) {
            return null;
        }
        $this->purposeHtml = null;
        $this->synopsisHtml = null;

        $id = $card['id'];
        $data = [
            'version' => self::VERSION,
            'id'      => $id,
            'title'   => $this->title($id, $card['kind'] === 'refentry'),
        ];

        $parent = $this->format->getParent($id);
        if ($parent && $parent !== 'ROOT' && $this->format->getFilename($parent) !== false) {
            $data['section'] = $this->title($parent, false);
        }

        $data['purpose'] = $card['purpose'] ?? null;
        $data['attributes'] = $card['attributes'] ?? null;
        $data['signature'] = $card['signature'] ?? null;
        $data['declaration'] = $card['declaration'] ?? null;
        $data['children'] = array_map(
            fn($child) => $this->text($this->format->getShortDescription($child)),
            $this->format->getChildren($id)
        );

        return array_filter($data, fn($value) => $value !== null && $value !== '' && $value !== []);
    }

    /**
     * Called with everything the format renders; adds it to the purpose or
     * synopsis being captured, if any
     */
    public function capture($data): void {
        if ($this->synopsisHtml !== null) {
            $this->synopsisHtml .= $data;
        }

        if ($this->purposeHtml !== null) {
            if ($this->skipPurposeData) {
                $this->skipPurposeData = false;
            } elseif ($this->excludedDepth === 0) {
                $this->purposeHtml .= $data;
            }
        }
    }

    // Page kinds: what kind of page a card is for decides where its purpose
    // comes from and which synopsis it takes

    /**
     * Called for each <refentry> and <phpdoc:varentry>: the page is a
     * refentry, unless it's a class (see markClass())
     */
    public function markRefentry(array $attrs): void {
        if ($this->opens($attrs) && end($this->cards)['kind'] === 'page') {
            $this->setField('kind', 'refentry');
        }
    }

    /**
     * Called for each <phpdoc:classref>, <phpdoc:exceptionref>, and
     * <reference> or <refentry> with a class, enum or exception role: the
     * page is a class
     */
    public function markClass(array $attrs): void {
        if ($this->opens($attrs)) {
            $this->setField('kind', 'class');
        }
    }

    // Purpose: a sentence or two saying what the page is about

    /**
     * Called for each <para> and <simpara>: a page's purpose is its first
     * paragraph, unless it's a refentry
     */
    public function paragraph(bool $open, array $props): void {
        if ($props['empty'] ?? false) {
            return;
        }

        if ($this->purposeHtml !== null) {
            $this->purposeDepth += $open ? 1 : -1;
            if ($this->purposeDepth === 0) {
                $this->finishPurpose();
            }
        } elseif ($open && $this->canStartPurpose('paragraph')) {
            $this->purposeHtml = '';
            $this->purposeDepth = 1;
        }
    }

    /** Called for each <refpurpose>: a refentry's purpose is its refpurpose */
    public function refpurpose(bool $open): void {
        if ($open && $this->canStartPurpose('refpurpose')) {
            $this->purposeHtml = '';
            // Leave out the refname that comes before the purpose
            $this->skipPurposeData = true;
        } elseif (!$open && $this->purposeHtml !== null) {
            $this->finishPurpose();
        }
    }

    /**
     * Called for each <note>, <example>, and admonition (<warning>,
     * <caution>, <tip>, <important>): a card's purpose can't come from
     * inside them
     */
    public function exclude(bool $open, array $props): void {
        if (!($props['empty'] ?? false)) {
            $this->excludedDepth += $open ? 1 : -1;
        }
    }

    // Synopses: the signature of a function or method, or the declaration of a class

    /**
     * Called for each <methodsynopsis>, <constructorsynopsis> and
     * <destructorsynopsis>: the signature of a refentry is the first one
     *
     * @param string $html What the synopsis element rendered to
     */
    public function methodSynopsis(bool $open, array $props, string $html): void {
        if (!$open) {
            $this->finishSynopsis('signature', $html);
        } elseif (!preg_match('/<methodname\b[^>]*>\s*<replaceable\b/', $props['innerXml'])) {
            // Skip placeholders, like the callbacks described on stream context pages
            $this->startSynopsis('refentry', 'signature');
        }
    }

    /**
     * Called for each <classsynopsis> and <enumsynopsis>: the declaration of
     * a class is the first line of its synopsis
     *
     * @param string $html What the synopsis element rendered to
     */
    public function classSynopsis(bool $open, array $props, string $html): void {
        $this->exclude($open, $props);

        if ($open) {
            $this->startSynopsis('class', 'declaration');
        } else {
            $this->finishSynopsis('declaration', $html);
        }
    }

    /**
     * Split a rendered synopsis into [text, class] pieces, where the class is
     * the one the page colors the text by (see pieceClass()), or null for
     * punctuation and whitespace.
     *
     * Attributes on the function or class itself come back separately, as a
     * list of pieces each; those on parameters stay in the synopsis.
     *
     * @return array{0: list<array{0: string, 1: ?string}>, 1: list<list<array{0: string, 1: ?string}>>}
     */
    public function synopsisPieces(string $html, bool $declaration): array {
        $dom = $this->parseHtml($html);

        $root = $dom->documentElement;
        if ($declaration) {
            // The declaration line, not the comment lines (like "Methods") that come after it
            $root = (new \DOMXPath($dom))->query(
                '//div[contains(concat(" ", @class, " "), " classsynopsisinfo ") and not(contains(@class, "classsynopsisinfo_comment"))]'
            )->item(0);
        }
        if ($root === null) {
            return [[], []];
        }

        $pieces = [];
        $attributes = [];
        $named = false;
        $this->collectPieces($root, null, false, $declaration, $named, $pieces, $attributes);

        return [
            $this->normalizePieces($pieces, $declaration),
            array_map(fn($attribute) => $this->normalizePieces($attribute, false), $attributes),
        ];
    }

    /**
     * Parse a fragment of HTML this format rendered (like a synopsis) into a
     * DOMDocument whose root element is a <div> wrapped around it
     */
    private function parseHtml(string $html): \DOMDocument {
        $dom = new \DOMDocument();

        // Don't warn about HTML the parser doesn't know
        $useInternalErrors = libxml_use_internal_errors(true);

        // The <div> gives the fragment a single root, since NOIMPLIED stops libxml adding <html><body>,
        // and the encoding stops it reading the text as ISO-8859-1
        $dom->loadHTML('<?xml encoding="UTF-8"><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($useInternalErrors);

        return $dom;
    }

    /**
     * The title shown on a page: the full title (not the titleabbrev) for
     * everything other than a refentry, where we use the refname
     */
    private function title(string $id, bool $isRefentry): string {
        return $this->text(
            $isRefentry ? $this->format->getShortDescription($id) : $this->format->getLongDescription($id)
        );
    }

    /** Plain text from HTML, with entities resolved and whitespace collapsed */
    private function text(string $html): string {
        $text = strip_tags(preg_replace('/<br\b[^>]*>/i', ' ', $html));
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
    }

    /** Whether the element with these attributes is the chunk of the current card */
    private function opens(array $attrs): bool {
        $card = end($this->cards);

        return $card !== false && $card['id'] === ($attrs[Reader::XMLNS_XML]['id'] ?? null);
    }

    private function setField(string $field, mixed $value): void {
        $this->cards[array_key_last($this->cards)][$field] = $value;
    }

    /**
     * Whether to start capturing the current card's purpose from this element
     *
     * @param 'refpurpose'|'paragraph' $element Refentries take their purpose
     *     from their refpurpose, and other pages from a paragraph
     */
    private function canStartPurpose(string $element): bool {
        $card = end($this->cards);

        return $card !== false
            && ($card['kind'] === 'refentry') === ($element === 'refpurpose')
            && !isset($card['purpose'])
            && $this->purposeHtml === null
            && $this->excludedDepth === 0;
    }

    /** Stop capturing the purpose, and set it on the current card unless it's empty */
    private function finishPurpose(): void {
        // A <para> works more like a <div>, and can hold code examples, tables, lists and the like
        // after its text; only the text before the first of those describes the page
        $html = preg_replace('/^\s*<p\b[^>]*>/', '', $this->purposeHtml);
        $html = preg_replace('/<(?:p|div|pre|table|ul|ol|dl|blockquote)\b.*/s', '', $html);
        $purpose = $this->text($html);
        $this->purposeHtml = null;
        $this->purposeDepth = 0;

        // Keep looking if the paragraph turned out to be empty
        if ($purpose !== '') {
            $this->setField('purpose', $purpose);
        }
    }

    /**
     * Start capturing a synopsis for the current card, if it's of this kind
     * and doesn't have this field yet
     *
     * @param 'refentry'|'class' $kind
     * @param 'signature'|'declaration' $field
     */
    private function startSynopsis(string $kind, string $field): void {
        $card = end($this->cards);
        if (
            $card !== false
            && $card['kind'] === $kind
            && !isset($card[$field])
            && $this->synopsisHtml === null
        ) {
            $this->synopsisHtml = '';
            $this->setField('synopsis', $field);
        }
    }

    /**
     * Stop capturing the synopsis, and set its pieces and attributes on the
     * current card unless they're empty
     *
     * @param 'signature'|'declaration' $field
     * @param string $closingHtml What the closing synopsis element rendered to
     */
    private function finishSynopsis(string $field, string $closingHtml): void {
        $card = end($this->cards);
        if ($this->synopsisHtml === null || ($card['synopsis'] ?? null) !== $field) {
            return;
        }

        [$pieces, $attributes] = $this->synopsisPieces($this->synopsisHtml . $closingHtml, $field === 'declaration');
        $this->synopsisHtml = null;
        if ($pieces !== []) {
            $this->setField($field, $pieces);
        }
        if ($attributes !== []) {
            $this->setField('attributes', $attributes);
        }
    }

    /**
     * Collapse whitespace, merge neighboring pieces of the same class and
     * trim the spaces that line breaks leave behind.
     *
     * @param list<array{0: string, 1: ?string}> $pieces
     * @return list<array{0: string, 1: ?string}>
     */
    private function normalizePieces(array $pieces, bool $declaration): array {
        $result = [];
        foreach ($pieces as [$text, $class]) {
            $text = preg_replace('/[\s\x{00A0}]+/u', ' ', $text);
            // Parentheses outside of types get pieces of their own, so the parameter list is easy to find
            $parts = $class === null
                ? preg_split('/([()])/', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY)
                : [$text];

            foreach ($parts as $part) {
                $last = array_key_last($result);
                if ($last !== null && str_ends_with($result[$last][0], ' ') && str_starts_with($part, ' ')) {
                    $part = substr($part, 1);
                }
                if ($part === '') {
                    continue;
                }
                $isParenthesis = $class === null && ($part === '(' || $part === ')');
                if (
                    $last !== null
                    && $result[$last][1] === $class
                    && !$isParenthesis
                    && !($class === null && in_array($result[$last][0], ['(', ')'], true))
                ) {
                    $result[$last][0] .= $part;
                } else {
                    $result[] = [$part, $class];
                }
            }
        }

        foreach ($result as $i => [$text, $class]) {
            // Attributes with several arguments put each on a line of its own, with a trailing comma
            if ($class === 'attribute') {
                $result[$i][0] = preg_replace(['/^(#\[[^(]*\()\s+/', '/,?\s*\)\]$/'], ['$1', ')]'], trim($text));
                continue;
            }
            if ($class !== null) {
                continue;
            }
            // Long synopses put each parameter on a line of its own
            if ($i > 0 && $result[$i - 1] === ['(', null]) {
                $text = ltrim($text);
            }
            if (isset($result[$i + 1]) && $result[$i + 1] === [')', null]) {
                $text = rtrim($text);
            }
            // The declaration ends where the class body opens
            if ($declaration && $i === array_key_last($result)) {
                $text = preg_replace('/\s*\{\s*$/', '', $text);
            }
            if ($i === 0) {
                $text = ltrim($text);
            }
            if ($i === array_key_last($result)) {
                $text = rtrim($text);
            }
            $result[$i][0] = $text;
        }

        return array_values(array_filter($result, fn($piece) => $piece[0] !== ''));
    }

    /**
     * The class of the pieces inside an element of a synopsis, from its CSS
     * classes: modifier, methodname, type, parameter, initializer or
     * attribute. In a declaration, the first class, interface or enum name is
     * the methodname and those after it (what it extends or implements) are
     * types.
     *
     * @param list<string> $classes
     * @param bool $named Whether the declaration's name has been found yet
     */
    private function pieceClass(array $classes, bool $declaration, bool &$named): ?string {
        if (!$declaration) {
            return current(array_intersect($classes, ['modifier', 'methodname', 'type', 'parameter', 'initializer', 'attribute'])) ?: null;
        }

        if (in_array('modifier', $classes, true)) {
            return 'modifier';
        }
        if (array_intersect(['classname', 'interfacename', 'exceptionname', 'enumname'], $classes)) {
            $class = $named ? 'type' : 'methodname';
            $named = true;
            return $class;
        }

        return null;
    }

    /**
     * Walk the synopsis HTML, adding [text, class] to $pieces for each run of
     * text, and the pieces of each attribute on the function or class itself
     * to $attributes.
     */
    private function collectPieces(
        \DOMNode $node,
        ?string $class,
        bool $inParam,
        bool $declaration,
        bool &$named,
        array &$pieces,
        array &$attributes
    ): void {
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMText) {
                $pieces[] = [$child->data, $class];
                continue;
            }
            if (!$child instanceof \DOMElement) {
                continue;
            }
            if ($child->tagName === 'br') {
                $pieces[] = [' ', $class];
                continue;
            }

            $classes = explode(' ', $child->getAttribute('class'));
            // Attributes on parameters stay, but those on the function or class itself are kept apart
            if (in_array('attribute', $classes, true) && ($declaration || !$inParam)) {
                $attribute = [];
                $this->collectPieces($child, 'attribute', true, false, $named, $attribute, $attributes);
                $attributes[] = $attribute;
                continue;
            }

            $this->collectPieces(
                $child,
                $class ?? $this->pieceClass($classes, $declaration, $named),
                $inParam || in_array('methodparam', $classes, true),
                $declaration,
                $named,
                $pieces,
                $attributes
            );
        }
    }
}
