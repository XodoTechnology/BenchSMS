<?php

namespace App\Commands;

use App\Libraries\WebhookForwarder;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class BenchSmsDeliver extends BaseCommand
{
    protected $group       = 'BenchSMS';
    protected $name        = 'benchsms:deliver';
    protected $description = 'Attempt pending webhook deliveries that are due.';

    public function run(array $params)
    {
        $sent = WebhookForwarder::flushDue();
        CLI::write("Delivered {$sent} webhook(s)", 'green');
    }
}
