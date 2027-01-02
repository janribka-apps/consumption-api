<?php

declare(strict_types=1);

namespace JR\Tracker\Enum;

enum MailerDriverEnum: string
{
  case SMTP = 'smtp';
  case POSTFIX = 'postfix';
}
