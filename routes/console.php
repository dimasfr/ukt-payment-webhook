<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('tagihan:kedaluwarsakan')->everyMinute()->withoutOverlapping();
