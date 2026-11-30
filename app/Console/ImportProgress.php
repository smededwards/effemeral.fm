<?php

namespace App\Console;

use Illuminate\Console\OutputStyle;

/**
 * Reports provider import details when an import is running from Artisan.
 */
class ImportProgress
{
    private ?OutputStyle $output = null;

    /**
     * Attach the current Artisan output stream.
     *
     * @param  OutputStyle  $output  The command output stream.
     */
    public function attach(OutputStyle $output): void
    {
        $this->output = $output;
    }

    /**
     * Write a normal progress line when console output is available.
     *
     * @param  string  $message  The progress message.
     */
    public function line(string $message): void
    {
        $this->output?->writeln($message);
    }

    /**
     * Write an informational progress line when console output is available.
     *
     * @param  string  $message  The progress message.
     */
    public function info(string $message): void
    {
        $this->output?->info($message);
    }

    /**
     * Write a warning progress line when console output is available.
     *
     * @param  string  $message  The warning message.
     */
    public function warn(string $message): void
    {
        $this->output?->warning($message);
    }
}
