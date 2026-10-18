<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

abstract class Controller
{
    protected function tenantAccountRule(Request $request): Exists
    {
        return Rule::exists('accounts', 'id')
            ->where('tenant_id', $request->attributes->get('tenant_id'));
    }
}
