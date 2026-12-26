<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('billing:generate-invoices --commit')
    ->dailyAt('00:10')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();

Schedule::command('billing:apply-package-changes')
    ->dailyAt('00:30')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();

Schedule::command('olt:sync')
    ->everyMinute()
    ->withoutOverlapping(5);

Schedule::command('olt:link')
    ->everyTwoMinutes()
    ->withoutOverlapping(5);

Schedule::command('isolation:reconcile')
    ->everyFiveMinutes()
    ->withoutOverlapping(10);

Schedule::command('isolation:sync --commit')
    ->everyFiveMinutes()
    ->withoutOverlapping(10);

Schedule::command('tripay:reconcile')
    ->everyFiveMinutes()
    ->withoutOverlapping(10);

Schedule::command('midtrans:reconcile')
    ->everyFiveMinutes()
    ->withoutOverlapping(10);

Schedule::command('services:check')
    ->everyTwoMinutes()
    ->withoutOverlapping(5);

Schedule::command('usage:collect')
    ->everyThirtyMinutes()
    ->withoutOverlapping(25);
