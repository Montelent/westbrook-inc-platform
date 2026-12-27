<?php

use Illuminate\Support\Facades\Artisan;

Artisan::command('platform:about', function () {
    $this->info(config('app.name').' application foundation');
})->purpose('Display platform foundation information');

