<?php

namespace App\Filament\Resources\Payments\Pages;

use App\Filament\Resources\Payments\PaymentResource;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;
use App\Support\RowTone;

class ListPayments extends ListRecords
{
    protected static string $resource = PaymentResource::class;

    /** Jelmagyarázat a sorok bal szélén lévő színsávhoz. */
    public function getSubheading(): string|Htmlable|null
    {
        return RowTone::legend(['alert' => 'visszatérítés']);
    }
}
