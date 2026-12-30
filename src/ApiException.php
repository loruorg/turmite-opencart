<?php

namespace Turmite\OpenCart;

/**
 * A request to the Turmite server that failed. The code is the HTTP status, or 0 without an answer.
 */
final class ApiException extends \Exception
{
    /** @var string */
    public $errorCode;

    public function __construct(string $message, int $status = 0, string $errorCode = '')
    {
        parent::__construct($message, $status);
        $this->errorCode = $errorCode;
    }
}
