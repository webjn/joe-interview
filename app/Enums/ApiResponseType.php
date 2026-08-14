<?php

namespace App\Enums;

enum ApiResponseType: string
{
    case SUCCESS = 'success';
    case ERROR = 'error';
    case VALIDATION_ERROR = 'validation_error';
}
