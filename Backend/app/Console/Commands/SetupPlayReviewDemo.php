<?php

namespace App\Console\Commands;

use App\Services\PlayReview\PlayReviewDemoProvisioner;
use Illuminate\Console\Command;
use Throwable;

class SetupPlayReviewDemo extends Command
{
    protected $signature = 'skillnexus:play-review-demo
        {--reset-passwords : Generate a new password when an environment variable is not set}
        {--confirm-play-review : Required when APP_ENV is production}';

    protected $description = 'Create or update the SkillNexus Play review center and accounts. Passwords are printed once and are not written to git.';

    public function handle(PlayReviewDemoProvisioner $provisioner): int
    {
        if ($this->laravel->environment('production') && ! $this->option('confirm-play-review')) {
            $this->error('Refusing to change the production database without --confirm-play-review.');
            $this->line('Run this only on the server that the Play build uses, after taking a backup.');

            return self::FAILURE;
        }

        try {
            $report = $provisioner->provision((bool) $this->option('reset-passwords'));
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $connection = (string) config('database.default');
        $database = (string) config('database.connections.'.$connection.'.database');
        $this->newLine();
        $this->info('SkillNexus Play review center is ready on this database.');
        $this->line('Connection: '.$connection);
        $this->line('Database: '.$database);
        $this->line('Center: '.PlayReviewDemoProvisioner::CENTER_NAME.' ('.PlayReviewDemoProvisioner::CENTER_CODE.')');
        $this->warn('Copy these credentials now. They are not stored in plain text and will not be printed again unless you reset them.');
        $this->newLine();

        foreach ($report['accounts'] as $account) {
            $this->line('Name: '.$account['name']);
            $this->line('Login ID: '.$account['login_id']);
            $this->line('Role: '.$account['role']);
            $this->line('Mobile app: '.($account['mobile'] ? 'yes' : 'no, web only'));
            if ($account['password'] === null) {
                $this->line('Password: unchanged. Set the matching SKILLNEXUS_REVIEW_*_PASSWORD variable or pass --reset-passwords to issue a new one.');
            } else {
                $this->line('Password: '.$account['password']);
            }
            $this->newLine();
        }

        $this->line('Finance cannot sign in on the mobile app. Use the four mobile Login IDs for Google Play review.');
        $this->line('These accounts are limited to the demo center, including the director account.');

        return self::SUCCESS;
    }
}
