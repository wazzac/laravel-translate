<?php

namespace Wazza\DomTranslate\Console;

use Illuminate\Console\Command;

class AdminPasswordCommand extends Command
{
    protected $signature = 'dom-translate:admin-password';

    protected $description = 'Generate the .env lines for the password login of the translation editor';

    public function handle(): int
    {
        $username = trim((string) $this->ask('Username', 'translator'));

        if (!preg_match('/^[\w.@-]{1,100}$/D', $username)) {
            $this->error('Use only letters, digits and . _ @ - in the username.');
            return self::FAILURE;
        }

        $password = (string) $this->secret('Password (at least 12 characters)');

        // bcrypt ignores everything after 72 bytes
        if (mb_strlen($password) < 12 || strlen($password) > 72) {
            $this->error('The password must have 12 to 72 characters.');
            return self::FAILURE;
        }

        if (!hash_equals($password, (string) $this->secret('Repeat the password'))) {
            $this->error('The passwords are not the same.');
            return self::FAILURE;
        }

        // the single quotes are required: a hash contains $, which is a variable in .env files
        $this->line('Add these lines to your .env file:');
        $this->newLine();
        $this->line('DOM_TRANSLATE_ADMIN_ENABLED=true');
        $this->line('DOM_TRANSLATE_ADMIN_ACCESS=password');
        $this->line('DOM_TRANSLATE_ADMIN_USERNAME=' . $username);
        $this->line("DOM_TRANSLATE_ADMIN_PASSWORD_HASH='" . password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]) . "'");

        return self::SUCCESS;
    }
}
