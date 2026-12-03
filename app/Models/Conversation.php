<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;

class Conversation extends Model
{
    protected $fillable = [
        'sender_id',
        'receiver_id',
    ];

    public function sender()
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function receiver()
    {
        return $this->belongsTo(User::class, 'receiver_id');
    }

    public function messages()
    {
        return $this->hasMany(Message::class);
    }

    public function latestMessage()
    {
        return $this->hasOne(Message::class)->latestOfMany();
    }

    /**
     * Find the 1:1 conversation between two users in either direction,
     * or create it (initiated by $first) if none exists.
     */
    public static function findOrCreateBetween(User $first, User $second): self
    {
        $conversation = static::query()
            ->where(function ($query) use ($first, $second) {
                $query->where('sender_id', $first->id)
                    ->where('receiver_id', $second->id);
            })
            ->orWhere(function ($query) use ($first, $second) {
                $query->where('sender_id', $second->id)
                    ->where('receiver_id', $first->id);
            })
            ->first();

        if ($conversation) {
            return $conversation;
        }

        try {
            return static::create([
                'sender_id' => $first->id,
                'receiver_id' => $second->id,
            ]);
        } catch (QueryException $e) {
            // A concurrent request created the conversation first (unique
            // pair index). Re-fetch it instead of failing.
            $conversation = static::query()
                ->where(function ($query) use ($first, $second) {
                    $query->where('sender_id', $first->id)
                        ->where('receiver_id', $second->id);
                })
                ->orWhere(function ($query) use ($first, $second) {
                    $query->where('sender_id', $second->id)
                        ->where('receiver_id', $first->id);
                })
                ->first();

            if ($conversation) {
                return $conversation;
            }

            throw $e;
        }
    }
}
