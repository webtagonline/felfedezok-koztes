<?php

namespace App\Filament\Resources\BillingoInvoices\Pages;

use App\Filament\Resources\BillingoInvoices\BillingoInvoiceResource;
use Filament\Resources\Pages\ListRecords;

class ListBillingoInvoices extends ListRecords
{
    protected static string $resource = BillingoInvoiceResource::class;
}
