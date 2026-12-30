<?php

use App\Console\Commands\CheckRelease;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Schedule::command('crm:remind')->everyMinute()->withoutOverlapping(10);

// Tiap email hanya terkirim sekali. Diulang tiap jam supaya tetap terkirim kalau server sempat mati di pagi hari.
Schedule::command('crm:remind-billing')->timezone(config('crm.timezone'))->hourly()->between('8:00', '20:00')->withoutOverlapping(30);

Schedule::command('crm:remind-invitations')->timezone(config('crm.timezone'))->hourly()->between('8:00', '20:00')->withoutOverlapping(30);

Schedule::command('crm:remind-invoices')->timezone(config('crm.timezone'))->hourly()->between('8:00', '20:00')->withoutOverlapping(30);

Schedule::command('crm:check-payments')->everyTenMinutes()->withoutOverlapping(30);

// Hanya di jam kerja, supaya pemberitahuannya tidak datang tengah malam.
Schedule::command('crm:automate')->timezone(config('crm.timezone'))->hourly()->between('8:00', '20:00')->withoutOverlapping(30);

// Berjalan hampir semenit penuh kalau ada broadcast, jadi di latar belakang supaya tugas lain tidak menunggu.
Schedule::command('crm:broadcast')->everyMinute()->withoutOverlapping(10)->runInBackground();

// Laravel tidak pernah membuang isi cache yang kedaluwarsa dari database, jadi tabelnya terus membesar.
Schedule::command('crm:prune-cache')->dailyAt('03:30')->timezone(config('crm.timezone'));

// Sesudah cadangan malam, dan diulang tiap malam sampai berhasil.
Schedule::command('crm:erase')->dailyAt('03:00')->timezone(config('crm.timezone'))->withoutOverlapping(60);

// Dibaca crm:check.
Schedule::call(fn () => Cache::forever(CheckRelease::HEARTBEAT, now()->timestamp))->everyMinute()->name('heartbeat');
