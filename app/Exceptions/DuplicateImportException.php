<?php

namespace App\Exceptions;

use Exception;

class DuplicateImportException extends Exception
{
    public function __construct(public readonly string $checksum)
    {
        parent::__construct("File dengan checksum {$checksum} sudah pernah diimpor.");
    }
}
