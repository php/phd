--TEST--
Card rendering - titles, purposes, children and class declarations
--FILE--
<?php
namespace phpdotnet\phd;

require_once __DIR__ . '/../../setup.php';

$config->forceIndex = true;
$config->xmlFile = __DIR__ . '/data/card_rendering_pages.xml';

$render = new Render();

$indexRepository = new IndexRepository(new \SQLite3(':memory:'));
$indexRepository->init();
$config->indexCache = $indexRepository;

// Indexing
$index = new TestIndex($indexRepository, $config, $outputHandler);
$render->attach($index);

$reader = new Reader($outputHandler);
$reader->open($config->xmlFile, null, LIBXML_PARSEHUGE);
$render->execute($reader);

$render->offsetUnset($index);

// Rendering
$format = new TestPHPWeb($config, $outputHandler);
$render->attach($format);

$reader = new Reader($outputHandler);
$reader->open($config->xmlFile, null, LIBXML_PARSEHUGE);
$render->execute($reader);
?>
--EXPECT--
Card: cards.examples
{"version":1,"id":"cards.examples","title":"Examples","section":"Cards","purpose":"The first paragraph outside of them is."}
Card: cards.code
{"version":1,"id":"cards.code","title":"Code","section":"Cards","purpose":"A paragraph can hold code, which isn't part of the purpose."}
Card: cards.table
{"version":1,"id":"cards.table","title":"Table","section":"Cards","purpose":"A paragraph can hold a table, which isn't either."}
Card: cardclass.count
{"version":1,"id":"cardclass.count","title":"CardClass::count","section":"The CardClass class","purpose":"Counts the cards"}
Card: class.cardclass
{"version":1,"id":"class.cardclass","title":"The CardClass class","section":"Cards","purpose":"A class for cards.","attributes":[[["#[\\Attribute]","attribute"]]],"declaration":[["final","modifier"],[" ",null],["class","modifier"],[" ",null],["CardClass","methodname"],[" ",null],["extends","modifier"],[" ",null],["ParentClass","type"],[" ",null],["implements","modifier"],[" ",null],["Countable","type"],[", ",null],["Stringable","type"]],"children":["CardClass::count"]}
Card: class.cardinterface
{"version":1,"id":"class.cardinterface","title":"The CardInterface interface","section":"Cards","declaration":[["interface","modifier"],[" ",null],["CardInterface","methodname"],[" ",null],["extends","modifier"],[" ",null],["Traversable","type"]]}
Card: enum.cardsuit
{"version":1,"id":"enum.cardsuit","title":"The CardSuit enum","section":"Cards","declaration":[["enum","modifier"],[" ",null],["CardSuit","methodname"]]}
Card: book.cards
{"version":1,"id":"book.cards","title":"Cards","purpose":"Cards are <small> previews of pages.","children":["Examples","Code","Table","CardClass","CardInterface","The CardSuit enum"]}
