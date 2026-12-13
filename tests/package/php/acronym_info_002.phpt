--TEST--
Acronym info 002 - Merged doc-base declarations use the first expansion for each acronym
--FILE--
<?php
namespace phpdotnet\phd;

require_once __DIR__ . "/../../setup.php";

$file = __DIR__ . "/acronym_info_002.dtd";
file_put_contents($file, <<<'DTD'
<!DOCTYPE PHPDOC [
<!--
<!ENTITY acronym.expansion.CLI "Unused">
-->
<!ENTITY cli '<acronym>CLI</acronym>'>
<!ENTITY acronym.expansion.CLI "Interface/Interpretador de Linha de Comando">
<!ENTITY acronym.expansion.CLI "Command Line Interpreter/Interface">
<!ENTITY acronym.expansion.API 'Application Programming
 Interface'>
<!ENTITY acronym.expansion.RD "Research &amp; Development">
]>
DTD);

print_r(Package_PHP_XHTML::generateAcronymInfo($file));
?>
--CLEAN--
<?php
unlink(__DIR__ . "/acronym_info_002.dtd");
?>
--EXPECT--
Array
(
    [API] => Application Programming Interface
    [CLI] => Interface/Interpretador de Linha de Comando
    [RD] => Research & Development
)
