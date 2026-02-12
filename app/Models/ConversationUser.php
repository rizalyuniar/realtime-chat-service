<?php

namespace App\Models;

// use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Database\Eloquent\SoftDeletes;

class ConversationUser extends Pivot
{
    use SoftDeletes; // optional: kalau nanti mau soft-delete join user ke conversation

    protected $table = 'conversation_user';

    protected $fillable = [
        'conversation_id',
        'user_id',
        'joined_at',
    ];

    protected $casts = [
        'joined_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    // Relasi balik (opsional, berguna kalau butuh query dari pivot)
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function conversation()
    {
        return $this->belongsTo(Conversation::class);
    }
}
