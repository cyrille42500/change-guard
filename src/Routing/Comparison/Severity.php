<?php

declare(strict_types=1);

namespace ChangeGuard\Routing\Comparison;

enum Severity: string
{
    case INFO = 'INFO';
    case WARNING = 'WARNING';
    case BREAKING = 'BREAKING';
}
