<?php

use App\Core\Access\Permissions;
use App\Core\Support\Money;
use App\Support\Icons;
use Illuminate\Support\HtmlString;

if (! function_exists('brl')) {
    function brl(int|float|null $cents): string
    {
        return Money::brl($cents);
    }
}

if (! function_exists('can_do')) {
    function can_do(string $ability): bool
    {
        return Permissions::can($ability);
    }
}

if (! function_exists('icon')) {
    /** 1.1.16 — ícone SVG da interface (ver App\Support\Icons). */
    function icon(string $name, string $class = 'ic'): HtmlString
    {
        return Icons::svg($name, $class);
    }
}
