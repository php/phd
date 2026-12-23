<?php
namespace phpdotnet\phd;

class Package_PHP_Web extends Package_PHP_XHTML {

    protected $sources = array();

    /** $var array<string, array<string, mixed>> */
    protected array $history = [];

    /** Collects the OpenGraph cards of the pages; see cards() */
    protected ?Package_PHP_Cards $cards = null;

    public function __construct(
        Config $config,
        OutputHandler $outputHandler
    ) {
        parent::__construct($config, $outputHandler);
        $this->registerFormatName("PHP-Web");
        $this->setTitle("PHP Manual");
        $this->setChunked(true);
        $this->setExt($this->config->ext === null ? ".php" : $this->config->ext);
        $this->exampleCounterIsPerPage = true;
    }

    public function close() {
        foreach ($this->getFileStream() as $fp) {
            fclose($fp);
        }
    }

    public function __destruct() {
        $this->close();
    }

    public function appendData($data) {
    	if ($this->appendToBuffer) {
    		$this->buffer .= $data;

    		return;
    	}

        $this->cards()?->capture($data);

        if ($this->flags & Render::CLOSE) {
            $fp = $this->popFileStream();
            fwrite($fp, $data);
            $this->writeChunk($this->CURRENT_CHUNK, $fp);
            fclose($fp);
            if ($card = $this->cards()?->close()) {
                $this->writeCard($card['id'], $card);
            }

            $this->flags ^= Render::CLOSE;
        } elseif ($this->flags & Render::OPEN) {
            $fp = fopen("php://temp/maxmemory", "r+");
            fwrite($fp, $data);
            $this->pushFileStream($fp);

            $this->flags ^= Render::OPEN;
        } elseif ($data !== null) {
            $fp = $this->getFileStream();
            fwrite(end($fp), $data);
        }
    }

    public function writeChunk($id, $fp) {
        $this->onNewPage();
        $filename = $this->getOutputDir() . $id . $this->getExt();

        rewind($fp);
        file_put_contents($filename, $this->header($id));
        file_put_contents($filename, $fp, FILE_APPEND);
        file_put_contents($filename, $this->footer($id), FILE_APPEND);
    }

    public function update($event, $value = null) {
        switch($event) {
        case Render::FINALIZE:
            $this->writeJsonIndex();
            break;

        case Render::CHUNK:
            $this->flags = $value;
            if ($value & Render::OPEN) {
                $this->cards()?->open($this->CURRENT_CHUNK);
            }
            break;

        case Render::STANDALONE:
            if ($value) {
                $this->registerElementMap(static::getDefaultElementMap());
                $this->registerTextMap(static::getDefaultTextMap());
            }
            break;

        case Render::INIT:
            $this->loadVersionAcronymInfo();
            $this->loadSourcesInfo();
            $this->setOutputDir($this->config->outputDir . strtolower($this->getFormatName()) . '/');
            $this->postConstruct();
            $this->loadHistoryInfo();
            if (file_exists($this->getOutputDir())) {
                if (!is_dir($this->getOutputDir())) {
                    throw new \Error('Output directory is a file?');
                }
            } else {
                if (!mkdir($this->getOutputDir(), 0777, true)) {
                    throw new \Error("Can't create output directory");
                }
            }
            if ($this->getFormatName() == "PHP-Web") {
                if (!$this->config->noToc && is_dir($this->getOutputDir() . 'toc')) {
                    $this->removeDir($this->getOutputDir() . 'toc');
                }
                if (!file_exists($this->getOutputDir() . "toc") || is_file($this->getOutputDir() . "toc")) {
                    mkdir($this->getOutputDir() . "toc", 0777, true) or die("Can't create the toc directory");
                }
                if (is_dir($this->getOutputDir() . 'cards')) {
                    $this->removeDir($this->getOutputDir() . 'cards');
                }
                mkdir($this->getOutputDir() . 'cards', 0777, true) or die("Can't create the cards directory");
            }
            if ($this->config->css) {
                $this->fetchStylesheet();
            }
            break;
        case Render::VERBOSE:
        	$this->outputHandler->v("Starting %s rendering", $this->getFormatName(), VERBOSE_FORMAT_RENDERING);
        	break;
        }
    }

    /* {{{ Removes a directory, recursively. Taken from: http://php.net/is_link */
    private function removeDir($path) {
        $dir = new \DirectoryIterator($path);
        foreach ($dir as $fileinfo) {
            if ($fileinfo->isFile() || $fileinfo->isLink()) {
                \unlink($fileinfo->getPathName());
            } elseif (!$fileinfo->isDot() && $fileinfo->isDir()) {
                $this->removeDir($fileinfo->getPathName());
            }
        }
        \rmdir($path);
    }

    public function header($id) {
        static $written_toc = array();
        $ext = $this->getExt();
        $parent = Format::getParent($id);
        $filename = "toc" . DIRECTORY_SEPARATOR . $parent . ".inc";
        $up = array(0 => null, 1 => null);
        $incl = '';

        $next = $prev = array(null, null);
        if ($parent && $parent != "ROOT") {
            $siblings = Format::getChildren($parent);
            if (!isset($written_toc[$filename])) {
                $written_toc[$filename] = true;

                $toc = $toc_deprecated = array();

                foreach($siblings as $sid) {
                    $sibling_short_desc = Format::getShortDescription($sid);

                    $entry = array(
                        Format::getFilename($sid).$ext,
                        $sibling_short_desc,
                    );

                    if ($this->deprecationInfo($sibling_short_desc) !== false) {
                        $toc_deprecated[] = $entry;
                    } else {
                        $toc[] = $entry;
                    }
                }

                $parents = array();
                $p = $parent;
                while (($p = Format::getParent($p)) && $p != "ROOT") {
                    $parents[] = array(
                        Format::getFilename($p).$ext,
                        Format::getShortDescription($p),
                    );
                }

                $content = '<?php
$TOC = ' . var_export($toc, true) . ';
$TOC_DEPRECATED = ' . var_export($toc_deprecated, true) . ';
$PARENTS = ' . var_export($parents, true) . ';';

                file_put_contents($this->getOutputDir() . $filename, $content);

                $this->outputHandler->v("Wrote TOC (%s)", $this->getOutputDir() . $filename, VERBOSE_TOC_WRITING);
            }

            $incl = 'include_once dirname(__FILE__) ."/toc/' .$parent. '.inc";';
            $up = array(Format::getFilename($parent).$ext, Format::getShortDescription($parent));

            if ($prevId = Format::getPrevious($id)) {
                $prev = array(
                    Format::getFilename($prevId).$ext,
                    Format::getShortDescription($prevId),
                );
            }
            if ($nextId = Format::getNext($id)) {
                $next = array(
                    Format::getFilename($nextId).$ext,
                    Format::getShortDescription($nextId),
                );
            }
        }

        $setup = array(
            "home" => array('index'.$ext, $this->getTitle()),
            "head" => array("UTF-8", $this->lang),
            "this" => array($id.$ext, Format::getShortDescription($id), Format::getLongDescription($id)),
            "up"   => $up,
            "prev" => $prev,
            "next" => $next,
            "alternatives" => $this->cchunk["alternatives"] ?? [],
            "source" => $this->sourceInfo($id),
        );
        $history = $this->history ?? [];

        $sourcePath = $setup["source"]["path"] ?? null;

        $setup["history"] = $sourcePath !== null
            ? ($history[$sourcePath] ?? [])
            : [];

        if ($this->getChildren($id)) {
            $lang = $this->config->language;
            $setup["extra_header_links"] = array(
                "rel"   => "alternate",
                "href"  => "/manual/{$lang}/feeds/{$id}.atom",
                "type"  => "application/atom+xml",
            );
        }
        $var = var_export($setup, true);

        return '<?php
include_once $_SERVER[\'DOCUMENT_ROOT\'] . \'/include/shared-manual.inc\';
$TOC = array();
$TOC_DEPRECATED = array();
$PARENTS = array();
'.$incl.'
$setup = '.$var.';
$setup["toc"] = $TOC;
$setup["toc_deprecated"] = $TOC_DEPRECATED;
$setup["parents"] = $PARENTS;
manual_setup($setup);

contributors($setup);

?>
';
    }

    public function footer($id) {
        return '<?php manual_footer($setup); ?>';
    }

    // OpenGraph cards: for each chunk, writes cards/<id>.json with what
    // php.net needs to draw the page's preview image.

    /**
     * Whether this format writes cards. PHP-Web does, but others based
     * on it (e.g. PHP-Chunked-XHTML) don't.
     */
    protected function writesCards(): bool {
        return $this->getFormatName() === 'PHP-Web';
    }

    /** The card collector, or null if this format doesn't write cards */
    protected function cards(): ?Package_PHP_Cards {
        if (!$this->writesCards()) {
            return null;
        }
        return $this->cards ??= new Package_PHP_Cards($this);
    }

    /**
     * Write a card to cards/<id>.json (TestPHPWeb prints it instead). A card
     * that can't be written is skipped with a warning, since the page is fine without it.
     */
    protected function writeCard(string $id, array $card): void {
        try {
            $json = json_encode($card, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            trigger_error(vsprintf("Can't encode the card for %s (%s), skipping", [$id, $e->getMessage()]), E_USER_WARNING);
            return;
        }

        if (file_put_contents($this->getOutputDir() . 'cards/' . $id . '.json', $json) === false) {
            trigger_error(vsprintf("Can't write the card for %s, skipping", [$id]), E_USER_WARNING);
        }
    }

    public function transformFromMap($open, $tag, $name, $attrs, $props) {
        $retval = parent::transformFromMap($open, $tag, $name, $attrs, $props);
        // Paragraphs mapped to plain <p> tags render here; a page's first one can be its card's purpose
        if ($name === 'para' || $name === 'simpara') {
            $this->cards()?->paragraph($open, $props);
        }
        return $retval;
    }

    public function format_refpurpose($open, $tag, $attrs, $props) {
        $retval = parent::format_refpurpose($open, $tag, $attrs, $props);
        $this->cards()?->refpurpose($open);
        return $retval;
    }

    public function format_methodsynopsis($open, $name, $attrs, $props) {
        $retval = parent::format_methodsynopsis($open, $name, $attrs, $props);
        $this->cards()?->methodSynopsis($open, $props, $retval);
        return $retval;
    }

    public function format_classsynopsis($open, $name, $attrs, $props) {
        $retval = parent::format_classsynopsis($open, $name, $attrs, $props);
        $this->cards()?->classSynopsis($open, $props, $retval);
        return $retval;
    }

    public function format_enumsynopsis($open, $name, $attrs, $props) {
        $retval = parent::format_enumsynopsis($open, $name, $attrs, $props);
        $this->cards()?->classSynopsis($open, $props, $retval);
        return $retval;
    }

    public function format_refentry($open, $name, $attrs, $props) {
        $retval = parent::format_refentry($open, $name, $attrs, $props);
        if ($open) {
            $this->cards()?->markRefentry($attrs);
        }
        return $retval;
    }

    public function format_varentry_chunk($open, $name, $attrs, $props) {
        $retval = parent::format_varentry_chunk($open, $name, $attrs, $props);
        if ($open) {
            $this->cards()?->markRefentry($attrs);
        }
        return $retval;
    }

    public function format_class_chunk($open, $name, $attrs, $props) {
        $retval = parent::format_class_chunk($open, $name, $attrs, $props);
        if ($open) {
            $this->cards()?->markClass($attrs);
        }
        return $retval;
    }

    public function format_note($open, $name, $attrs, $props) {
        $retval = parent::format_note($open, $name, $attrs, $props);
        $this->cards()?->exclude($open, $props);
        return $retval;
    }

    public function format_admonition($open, $name, $attrs, $props) {
        $retval = parent::format_admonition($open, $name, $attrs, $props);
        $this->cards()?->exclude($open, $props);
        return $retval;
    }

    public function format_example($open, $name, $attrs, $props) {
        $retval = parent::format_example($open, $name, $attrs, $props);
        $this->cards()?->exclude($open, $props);
        return $retval;
    }

    protected function writeJsonIndex() {
        $this->outputHandler->v("Writing search indexes..", VERBOSE_FORMAT_RENDERING);
        [$entries, $descriptions] = $this->processJsonIndex();
        file_put_contents(
            $this->getOutputDir() . "search-index.json",
            json_encode($entries)
        );
        file_put_contents(
            $this->getOutputDir() . "search-description.json",
            json_encode($descriptions)
        );
        $this->outputHandler->v("Index written", VERBOSE_FORMAT_RENDERING);

        $entries = $this->processCombinedJsonIndex();
        file_put_contents(
            $this->getOutputDir() . "search-combined.json",
            json_encode($entries)
        );
        $entries = 'var localSearchIndexes = '. json_encode($entries) .';';
        file_put_contents(
            $this->getOutputDir() . "search-combined.js",
            $entries
        );
        $this->outputHandler->v("Combined Index written", VERBOSE_FORMAT_RENDERING);
    }

    /**
     * Processes the index to extract entries and descriptions. These are
     * used to generate the search index and the descriptions JSON files.
     */
    private function processJsonIndex(): array {
        $alwaysIncludeElements = [
            'refentry',
            'stream_wrapper',
            'phpdoc:classref',
            'phpdoc:exceptionref',
            'phpdoc:varentry',
        ];

        $entries = [];
        $descriptions = [];
        foreach($this->indexes as $id => $index) {
            if (
                (! $index['chunk'])
                && (! in_array($index['element'], $alwaysIncludeElements, true))
            ) {
                continue;
            }

            if ($index["sdesc"] === "" && $index["ldesc"] !== "") {
                $index["sdesc"] = $index["ldesc"];
                $bookOrSet = $this->findParentBookOrSet($index['parent_id']);
                if ($bookOrSet) {
                    $index["ldesc"] = Format::getLongDescription(
                        $bookOrSet['docbook_id']
                    );
                }
            }

            $entries[] = [
                $index["sdesc"], $index["filename"], $index["element"]
            ];
            $descriptions[$id] = html_entity_decode($index["ldesc"]);
        }
        return [$entries, $descriptions];
    }

    private function processCombinedJsonIndex(): array
    {
        $alwaysIncludeElements = [
            'refentry',
            'stream_wrapper',
            'phpdoc:classref',
            'phpdoc:exceptionref',
            'phpdoc:varentry',
        ];

        $entries = [];
        $indexes = $this->indexRepository->getIndexesWithDuplicates();
        foreach ($indexes as $index) {
            if (
                (! $index['chunk'])
                && (! in_array($index['element'], $alwaysIncludeElements, true))
            ) {
                continue;
            }

            if ($index["sdesc"] === "" && $index["ldesc"] !== "") {
                $index["sdesc"] = $index["ldesc"];
                $bookOrSet = $this->findParentBookOrSet($index['parent_id']);
                if ($bookOrSet) {
                    $index["ldesc"] = Format::getLongDescription(
                        $bookOrSet['docbook_id']
                    );
                }
            }

            $nameParts = explode('::', $index['sdesc']);
            $methodName = array_pop($nameParts);

            $type = 'General';
            switch ($index['element']) {
                case "phpdoc:varentry":
                    $type = "Variable";
                    break;

                case "refentry":
                    $type = "Function";
                    break;

                case "phpdoc:exceptionref":
                    $type = "Exception";
                    break;

                case "phpdoc:classref":
                    $type = "Class";
                    break;

                case "set":
                case "book":
                case "reference":
                    $type = "Extension";
                    break;
            }

            $entries[] = [
                'id' => $index['filename'],
                'name' => $index['sdesc'],
                'description' => html_entity_decode($index['ldesc']),
                'tag' => $index['element'],
                'type' => $type,
                'methodName' => $methodName,
            ];
        }
        return $entries;
    }

    /**
     * Finds the closest parent book or set in the index hierarchy.
     */
    private function findParentBookOrSet(string $id): ?array
    {
        // array_key_exists() to guard against undefined array keys, either for
        // root elements (no parent) or in case the index structure is broken.
        while (array_key_exists($id, $this->indexes)) {
            $parent = $this->indexes[$id];
            $element = $parent['element'];

            if ($element === 'book' || $element === 'set') {
                return $parent;
            }

            $id = $parent['parent_id'];
        }

        return null;
    }

    public function loadSourcesInfo() {
        $this->sources = self::generateSourcesInfo($this->config->phpwebSourcesFilename);
    }

    public static function generateSourcesInfo($filename) {
        static $info;
        if ($info) {
            return $info;
        }
        if (!is_file($filename)) {
            trigger_error(vsprintf("Can't find sources file (%s), skipping!", [$filename]), E_USER_NOTICE);
            return array();
        }

        $r = new \XMLReader;
        if (!$r->open($filename)) {
            throw new \Error(vsprintf("Can't open the sources file (%s)", [$filename]));
            return array();
        }
        $info = array();
        $r->read();
        while($r->read()) {
            if (
                $r->moveToAttribute("id")
                && ($id = $r->value)
                && $r->moveToAttribute("lang")
                && ($lang = $r->value)
                && $r->moveToAttribute("path")
                && ($path = $r->value)
            ) {
                $info[$id] = array("lang" => $lang, "path" => $path);
                $r->moveToElement();
            }
        }
        $r->close();
        return $info;
    }

    public function sourceInfo($id) {
        if (!isset($this->sources[$id])) {
            trigger_error(vsprintf("Missing source for: %s", [$id]), E_USER_WARNING);
        }
        return isset($this->sources[$id]) ? $this->sources[$id] : null;
    }

    public function loadHistoryInfo() {
        if (!is_file($this->config->phpwebHistoryFilename)) {
            $this->history = [];
            return;
        }

        $history = include $this->config->phpwebHistoryFilename;

        $this->history = (is_array($history)) ? $history : [];
    }
}
