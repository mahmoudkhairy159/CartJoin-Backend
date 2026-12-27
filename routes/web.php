<?php

declare(strict_types=1);

use App\Http\Middleware\SetApiLanguage;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->middleware(SetApiLanguage::class);
