<?php
namespace phpdotnet\phd;

class TestPHPWeb extends Package_PHP_Web {
    public function __construct(
        Config $config,
        OutputHandler $outputHandler
    ) {
        parent::__construct($config, $outputHandler);
    }

    public function update($event, $value = null) {
        switch($event) {
            case Render::CHUNK:
                parent::update($event, $value);
                break;
            case Render::STANDALONE:
                parent::update($event, $value);
                break;
            case Render::INIT:
                $this->setOutputDir($this->config->outputDir . strtolower($this->getFormatName()) . '/');
                break;
            // No verbose
        }
    }

    public function writeChunk($id, $fp) {
        $this->onNewPage();
    }

    protected function writeCard(string $id, array $card): void {
        echo 'Card: ' . $id . PHP_EOL;
        echo json_encode($card, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL;
    }
}
