<?php

namespace App\Domain\Notifications\Sms;

use RuntimeException;

/** The SMS provider did not accept a message. */
class SmsException extends RuntimeException {}
