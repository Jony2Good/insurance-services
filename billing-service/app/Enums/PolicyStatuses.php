<?php

namespace App\Enums;

enum PolicyStatuses: int
{
    case NEW = 0;
    case CALCED_SUCCESS = 1;
    case PAYMENT_SUCCESS = 2;
    case PAYMENT_FAILED = 3;  
    case ERROR = 4;  
    case COMPLETED = 5;
    case ABORTED = 6;
    case AUTO_ABORTED = 7;
    case AUTO_CHECKED = 8;
    case AUTO_UNDER_INSPECTION = 9;

    case PAYMENT_ERROR = 10;
    case NSIS_ERROR = 11;

    case MONEY_REFAUND = 12;
}
