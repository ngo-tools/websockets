<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;

class TerminateReverb extends Command
{
    protected $signature = 'reverb:terminate';

    protected $description = 'Terminates Reverb';

    public function handle()
    {
        Process::run('sudo supervisorctl restart '.config('services.reverb.supervisor.daemon.name'));
    }
}
