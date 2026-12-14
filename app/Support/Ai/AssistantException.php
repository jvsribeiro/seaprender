<?php

namespace App\Support\Ai;

use RuntimeException;

/**
 * The message is safe to show to the teacher. Provider details go to the log, never to the screen.
 */
class AssistantException extends RuntimeException {}
