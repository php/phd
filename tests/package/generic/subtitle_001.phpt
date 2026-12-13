--TEST--
GH-258: Render a chapter subtitle separately from its title and body
--FILE--
<?php
namespace phpdotnet\phd;

require_once __DIR__ . "/../../setup.php";

$config->xmlFile = __DIR__ . "/data/subtitle_001.xml";

$format = new TestGenericChunkedXHTML($config, $outputHandler);
$render = new TestRender(new Reader($outputHandler), $config, $format);
$render->run();
?>
--EXPECT--
Filename: installation.html
Content:
<div id="installation" class="chapter">
 <h1>Installation</h1>
 <p class="subtitle">Using PECL</p>
 <p class="para">Install the extension.</p>
</div>
