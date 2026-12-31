<?php
declare(strict_types=1);

namespace Merlitti\Ugo\IO;

interface ChannelInterface
{
    public function read(): ?string;

    public function write(string $message): void;

    public function writeDebug(string $message): void;
}