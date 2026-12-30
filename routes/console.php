<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('payments:reconcile')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('auth:prune')->daily();
Schedule::command('queue:prune-failed --hours=168')->daily();
