<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ConversationResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();

        // The displayed name/phone always belong to the *other* party,
        // never to the viewer.
        $other = $this->sender_id === $user?->id ? $this->receiver : $this->sender;

        return [
            'conversation' => $this->id,
            'sender_id' => $this->sender_id,
            'receiver_id' => $this->receiver_id,
            'conversation_name' => $other?->name,
            'other_party' => $other ? [
                'id' => $other->id,
                'name' => $other->name,
                'phone' => $other->phone,
            ] : null,
            'receiver_number' => $other?->phone,
            'messages_count' => $this->whenCounted('messages'),
            'latest_message' => new MessageResource($this->whenLoaded('latestMessage')),
            'messages' => MessageResource::collection($this->whenLoaded('messages')),
        ];
    }
}
