<?php
namespace phpdotnet\phd;

class TestRender extends Render {
    public function __construct(
        protected Reader $reader,
        protected Config $config,
        protected ?Format $format = null,
        protected ?Index $index = null,
    ) {}

    public function run() {
        if ($this->index && $this->config->requiresIndexing()) {
            // Tests run in parallel and share the output directory, so another
            // worker may create it between the check and the mkdir()
            if (!is_dir($this->config->outputDir)
                && !@mkdir($this->config->outputDir, 0755)
                && !is_dir($this->config->outputDir)
            ) {
                throw new \RuntimeException("Can't create the output directory " . $this->config->outputDir);
            }
            $this->attach($this->index);
            $this->reader->open($this->config->xmlFile);
            $this->execute($this->reader);
            $this->offsetUnset($this->index);
        }

        if ($this->format !== null) {
            $this->attach($this->format);
        }

        if (count($this) > 0) {
            $this->reader->open($this->config->xmlFile);
            $this->execute($this->reader);
        }
    }

    public function getIndex(): ?Index {
        return $this->index;
    }
}
