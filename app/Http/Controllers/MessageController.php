<?php

namespace App\Http\Controllers;

use App\Events\MessageSent;
use App\Http\Requests\Chat\StoreMessage;
use App\Http\Requests\Chat\UpdateMessage;
use App\Http\Resources\MessageResource;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class MessageController extends Controller
{
    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreMessage $request)
    {
        $user = Auth::user();
        $data = $request->validated();

        $receiver = User::where('phone', $data['receiver_phone'])->firstOrFail();

        if ($receiver->id === $user->id) {
            return response()->json([
                'message' => 'You cannot send a message to yourself.',
            ], 422);
        }

        $message = DB::transaction(function () use ($user, $receiver, $data) {
            if (! empty($data['conversation_id'])) {
                $conversation = Conversation::findOrFail($data['conversation_id']);

                // Only a participant may write into an existing conversation.
                $this->authorize('view', $conversation);

                // The receiver must be the other participant of that
                // conversation; it is never taken from caller input alone.
                $otherId = $conversation->sender_id === $user->id
                    ? $conversation->receiver_id
                    : $conversation->sender_id;

                if ($otherId !== $receiver->id) {
                    abort(422, 'The receiver does not belong to this conversation.');
                }
            } else {
                $conversation = Conversation::findOrCreateBetween($user, $receiver);
            }

            return Message::create([
                'sender_id' => $user->id,
                'receiver_id' => $receiver->id,
                'conversation_id' => $conversation->id,
                'message' => $data['message'],
            ]);
        });

        // Dispatch only after the transaction commits, so a rollback can
        // never leak a broadcast for a message that was not stored.
        MessageSent::dispatch($message)->afterCommit();

        return response()->json([
            'message' => 'message sent successfully',
            'data' => new MessageResource($message),
        ], 201);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateMessage $request, int $id)
    {
        $message = Message::findOrFail($id);

        $this->authorize('update', $message);

        $message->update($request->only('message'));

        return response()->json([
            'message' => 'Successfully updated',
            'data' => new MessageResource($message),
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(int $id)
    {
        $message = Message::findOrFail($id);

        $this->authorize('delete', $message);

        $message->delete();

        return response()->json([
            'message' => 'successful deleted',
        ], 200);
    }
}
