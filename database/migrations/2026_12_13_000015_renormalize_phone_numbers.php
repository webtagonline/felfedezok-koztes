<?php

use App\Services\Hid\PhoneNormalizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** A „0036…” / „036…” alakú telefonszámok egységesítése (+36…), hogy a duplikált ügyfelek megtalálhatók legyenek. */
    public function up(): void
    {
        DB::table('people')->whereNotNull('phone')->orderBy('id')->chunkById(500, function ($people) {
            foreach ($people as $person) {
                $normalized = PhoneNormalizer::normalize($person->phone);
                if ($normalized !== $person->phone) {
                    DB::table('people')->where('id', $person->id)->update(['phone' => $normalized]);
                }
            }
        });
    }

    public function down(): void
    {
        // Nem visszafordítható (a régi alak nem kell).
    }
};
