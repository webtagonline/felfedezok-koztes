<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Mailster-lista (csak olvasható másolat). */
class NewsletterList extends Model
{
    protected $fillable = ['source_site', 'mailster_id', 'name', 'slug', 'description', 'subscribers'];
}
