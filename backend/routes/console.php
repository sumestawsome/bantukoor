<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Cron harian Reminder Engine BantuKoor pukul 12.00 siang WITA
Schedule::command('bantukoor:send-reminders')
    ->dailyAt('12:00')
    ->timezone('Asia/Makassar')
    ->withoutOverlapping();

// Cron Health Check Dual AI Provider (Gemini & Groq) setiap 15 menit (independen dari reminder)
Schedule::command('ai:health-check')
    ->everyFifteenMinutes()
    ->timezone('Asia/Makassar')
    ->withoutOverlapping();

