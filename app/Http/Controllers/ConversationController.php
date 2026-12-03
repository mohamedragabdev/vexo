<?php

namespace App\Http\Controllers;

use App\Http\Resources\ConversationResource;
use App\Http\Resources\MessageResource;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Support\Facades\Auth;

class ConversationController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $user = Auth::user();

        // Opening the inbox delivers pending messages: anything addressed
        // to the viewer that is still 'send' becomes 'received'.
        Message::where('receiver_id', $user->id)
            ->where('status', 'send')
            ->update(['status' => 'received']);

        $conversations = Conversation::where(function ($query) use ($user) {
            $query->where('sender_id', $user->id)->orWhere('receiver_id', $user->id);
        })->with(['sender', 'receiver', 'latestMessage'])
            ->withCount('messages')
            ->latest()
            ->paginate(15);

        return ConversationResource::collection($conversations);
    }

    /**
     * Display the specified resource.
     */
    public function show(int $conversation)
    {
        $user = Auth::user();
        $conversation = Conversation::where(function ($query) use ($user) {
            $query->where('sender_id', $user->id)->orWhere('receiver_id', $user->id);
        })->findOrFail($conversation);
        $this->authorize('view', $conversation);

        $conversation->messages()
            ->where('receiver_id', $user->id)
            ->whereIn('status', ['send', 'received'])
            ->update(['status' => 'seen']);

        $conversation->load(['sender', 'receiver', 'latestMessage']);
        $conversation->loadCount('messages');

        return new ConversationResource($conversation);
    }

    /**
     * Display a paginated list of the conversation's messages.
     */
    public function messages(int $conversation)
    {
        $user = Auth::user();
        $conversation = Conversation::where(function ($query) use ($user) {
            $query->where('sender_id', $user->id)->orWhere('receiver_id', $user->id);
        })->findOrFail($conversation);
        $this->authorize('view', $conversation);

        $messages = $conversation->messages()
            ->with(['sender', 'receiver'])
            ->latest()
            ->paginate(50);

        return MessageResource::collection($messages);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(int $conversation)
    {
        $user = Auth::user();
        $conversation = Conversation::where(function ($query) use ($user) {
            $query->where('sender_id', $user->id)->orWhere('receiver_id', $user->id);
        })->findOrFail($conversation);
        $this->authorize('delete', $conversation);
        $conversation->delete();

        return response()->json([
            'message' => 'success deleted',
        ], 200);
    }
}
