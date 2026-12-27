<?php

namespace App\Console\Commands;

use App\Domain\Content\LanguagePack;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('languages:import
    {code?* : Language codes (default: every registered language that has a pack)}
    {--dry-run : Count what would be written, write nothing}')]
#[Description('Fills the empty fields of a language from its ready translations (database/data/languages/<code>.json)')]
class ImportLanguagePack extends Command
{
    public function handle(): int
    {
        $codes = (array) $this->argument('code') ?: LanguagePack::available();

        if ($codes === []) {
            $this->components->info('Hazır çevirisi olan dil yok.');

            return self::SUCCESS;
        }

        $failed = false;

        foreach ($codes as $code) {
            if (! LanguagePack::exists((string) $code)) {
                $this->components->error($code.': hazır çeviri dosyası yok.');
                $failed = true;

                continue;
            }

            $dryRun = (bool) $this->option('dry-run');
            $result = LanguagePack::import((string) $code, $dryRun);

            /* A dry run says what it would write: nothing has been written. */
            $this->components->info(sprintf(
                $dryRun
                    ? '%s: %d alan yazılacak, %d alan zaten dolu, %d alanın Türkçesi pakette yok. Hiçbir şey yazılmadı.'
                    : '%s: %d alan yazıldı, %d alan zaten doluydu, %d alanın Türkçesi pakette yok.',
                $code,
                $result['filled'],
                $result['kept'],
                $result['unknown'],
            ));

            foreach ($result['failed'] as $line) {
                $this->components->warn($line);
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
