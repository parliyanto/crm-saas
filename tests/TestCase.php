<?php

namespace Tests;

use App\Enums\Role;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Impor kontak memasang batas waktu, dan di sini satu proses dipakai banyak tes.
        set_time_limit(0);
    }

    protected function workspace(string $name = 'Maju Jaya'): Workspace
    {
        return Workspace::register($name, User::factory()->create());
    }

    protected function member(Workspace $workspace, Role $role): User
    {
        $user = User::factory()->create();
        $workspace->addMember($user, $role);

        return $user;
    }

    /** Menjalankan $callback dengan workspace aktif, seperti di seeder atau job. */
    protected function in(Workspace $workspace, callable $callback): mixed
    {
        return app(CurrentWorkspace::class)->run($workspace, $callback);
    }

    /** Masuk sebagai $user dan membuka $workspace, untuk tes komponen Livewire. */
    protected function openAs(User $user, Workspace $workspace): void
    {
        $this->actingAs($user);
        Filament::setCurrentPanel('app');
        Filament::setTenant($workspace);
        Filament::bootCurrentPanel();
    }
}
