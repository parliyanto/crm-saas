<?php

namespace Tests\Concerns;

use Filament\Schemas\Components\Wizard;
use Illuminate\Http\UploadedFile;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

trait UploadsImportFile
{
    /** @param class-string $page */
    private function uploadTo(string $page, string $content, string $name): Testable
    {
        // Penanda langkah di browser tidak ikut tersimpan di server, jadi asalnya disebut di sini.
        Testable::macro('leaveStep', function (int $index): Testable {
            /** @var Testable $this */
            $wizard = $this->instance()->form->getComponent(fn ($component): bool => $component instanceof Wizard);

            return $this->call('callSchemaComponentMethod', $wizard->getKey(), 'nextStep', [$index]);
        });

        return Livewire::test($page)
            ->set('data.file', UploadedFile::fake()->createWithContent($name, $content))
            ->leaveStep(0);
    }
}
