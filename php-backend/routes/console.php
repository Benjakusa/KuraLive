<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('polls:close-expired')->everyMinute()->withoutOverlapping();
Schedule::command('db:partitions:maintain')->dailyAt('00:15')->withoutOverlapping();
Schedule::command('sessions:purge-expired')->dailyAt('02:15')->withoutOverlapping();
