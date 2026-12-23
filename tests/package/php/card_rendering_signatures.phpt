--TEST--
Card rendering - function and method signatures
--FILE--
<?php
namespace phpdotnet\phd;

require_once __DIR__ . '/../../setup.php';

$config->forceIndex = true;
$config->xmlFile = __DIR__ . '/data/card_rendering_signatures.xml';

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
Card: function.card-simple
{"version":1,"id":"function.card-simple","title":"card_simple","section":"Card Functions","purpose":"Find the needle in a \"haystack\"","signature":[["function","modifier"],[" ",null],["card_simple","methodname"],["(",null],["string","type"],[" ",null],["$haystack","parameter"],[", ",null],["int","type"],[" ",null],["$offset","parameter"],[" = 0","initializer"],[")",null],[": ",null],["int|false","type"]]}
Card: function.card-long
{"version":1,"id":"function.card-long","title":"card_long","section":"Card Functions","purpose":"A long signature with every kind of parameter","attributes":[[["#[\\NoDiscard]","attribute"]],[["#[\\Deprecated(since: '8.5', message: \"use card_simple() instead\")]","attribute"]]],"signature":[["function","modifier"],[" ",null],["card_long","methodname"],["(",null],["array","type"],[" ",null],["&$array","parameter"],[", ",null],["#[\\SensitiveParameter]","attribute"],[" ",null],["?string","type"],[" ",null],["$password","parameter"],[" = null","initializer"],[", ",null],["int","type"],[" ",null],["$flags","parameter"],[" = ?","initializer"],[", ",null],["mixed","type"],[" ",null],["...$values","parameter"],[")",null],[": ",null],["(Countable&Traversable)|null","type"]]}
Card: cardclass.method
{"version":1,"id":"cardclass.method","title":"CardClass::method","section":"Card Functions","purpose":"A method without parameters","signature":[["public","modifier"],[" ",null],["static","modifier"],[" ",null],["function","modifier"],[" ",null],["CardClass::method","methodname"],["(",null],[")",null],[": ",null],["void","type"]]}
Card: context.card
{"version":1,"id":"context.card","title":"Card context options","section":"Card Functions","purpose":"Card context option listing"}
Card: ref.cards
{"version":1,"id":"ref.cards","title":"Card Functions","children":["card_simple","card_long","CardClass::method","Card context options"]}
