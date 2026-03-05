<?php

namespace Wevitos\Laravel;

use Illuminate\Foundation\Exceptions\Handler as BaseHandler;
use Wevitos\Wevitos;

class ExceptionHandler extends BaseHandler
{
    public function report(\Throwable $e): void
    {
        if ($this->shouldReport($e)) {
            Wevitos::notify($e);
        }

        parent::report($e);
    }
}
