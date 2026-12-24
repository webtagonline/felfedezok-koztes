<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Az irodában szerkeszthető beállítás: kulcs és szöveges érték. Titok (jelszó, kulcs) nem kerül ide, az a szerver .env fájljában van. */
class Setting extends Model
{
    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = ['key', 'value'];
}
