<?php
declare(strict_types=1);

namespace Merlitti\Ugo\IO;

class ConsoleChannel implements ChannelInterface
{
    /**
     * @param resource $in
     * @param resource $out
     */
    public function __construct(
        private $in = STDIN,
        private $out = STDOUT,
        private readonly bool $debug = false,
    ) {
    }

    public function read(): ?string
    {
        $line = fgets($this->in);
        if ($line === false) {
            return null;
        }
        return trim($line);
    }

    public function write(string $message): void
    {
        fwrite($this->out, $message . PHP_EOL);
    }

    public function writeDebug(string $message): void
    {
        if ($this->debug) {
            fwrite($this->out, $message . PHP_EOL);
        }
    }
}
