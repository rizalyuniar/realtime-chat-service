<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Conversation extends Model
{
    use SoftDeletes;

    protected $table = 'conversations';

    protected $fillable = [
        'name',
        'type',  // 'private' atau 'group'
    ];

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'conversation_user')
                    ->withPivot('joined_at');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /**
     * Helper: Buat atau ambil conversation private antara 2 user
     */
    public static function getOrCreatePrivate(int $user1Id, int $user2Id): self
    {
        if ($user1Id === $user2Id) {
            throw new \InvalidArgumentException('Tidak bisa membuat conversation dengan diri sendiri');
        }

        // Sort supaya selalu konsisten (hindari duplikat A-B vs B-A)
        [$userA, $userB] = [$user1Id, $user2Id];
        if ($userA > $userB) {
            [$userA, $userB] = [$userB, $userA];
        }

        // Cari conversation private yang sudah ada dengan tepat 2 participant ini
        $conversation = self::where('type', 'private')
            ->whereHas('users', fn($q) => $q->where('user_id', $userA))
            ->whereHas('users', fn($q) => $q->where('user_id', $userB))
            ->whereDoesntHave('users', fn($q) => $q->whereNotIn('user_id', [$userA, $userB]))
            ->first();

        // Kalau sudah ada → langsung return
        if ($conversation) {
            return $conversation;
        }

        // Kalau belum ada → buat baru + attach user
        return \DB::transaction(function () use ($userA, $userB) {
            $conversation = self::create([
                'type' => 'private',
                'name' => null,
            ]);

            $conversation->users()->attach([
                $userA => ['joined_at' => now()],
                $userB => ['joined_at' => now()],
            ]);

            return $conversation;
        });
    }

    public function hasUser(int $userId): bool
    {
        return $this->users()->where('user_id', $userId)->exists();
    }
}
