<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Mailster-kampány és eredményei (csak olvasható másolat). */
class NewsletterCampaign extends Model
{
    protected $fillable = [
        'source_site', 'mailster_id', 'title', 'subject', 'status', 'lists', 'scheduled_at', 'finished_at',
        'sent', 'opens', 'clicks', 'unsubscribes', 'bounces', 'url',
    ];

    protected function casts(): array
    {
        return [
            'lists' => 'array',
            'scheduled_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function openRate(): ?float
    {
        return $this->sent ? round($this->opens / $this->sent * 100, 1) : null;
    }

    public function clickRate(): ?float
    {
        return $this->sent ? round($this->clicks / $this->sent * 100, 1) : null;
    }
}
