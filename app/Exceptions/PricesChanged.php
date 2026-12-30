<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

class PricesChanged extends Exception
{
    public function __construct(private float $total)
    {
        parent::__construct('Menu prices have changed. Check the new total and try again.');
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'code' => 'prices_changed', 'total' => $this->total], 409);
    }
}
