<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class SupportTicket extends Model
{
    protected $fillable = [
        'ticket_code',
        'user_id',
        'appointment_id',
        'category',
        'subject',
        'message',
        'admin_resolution_note',
        'status',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class, 'appointment_id');
    }

    public static function generateTicketCode(): string
    {
        do {
            $code = 'TKT-'.strtoupper(Str::random(6));
        } while (self::query()->where('ticket_code', $code)->exists());

        return $code;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'in_progress' => 'In Progress',
            'resolved' => 'Resolved',
            default => 'Open',
        };
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            'in_progress' => 'ps-tag-sand',
            'resolved' => 'ps-tag-pine',
            default => 'ps-tag-ochre',
        };
    }
}
