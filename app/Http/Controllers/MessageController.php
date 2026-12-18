<?php

namespace App\Http\Controllers;

use App\Events\MessageSent;
use App\Jobs\SendExpoPushJob;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Database\QueryException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MessageController extends Controller
{
    public function index(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorize('view', $conversation);

        $limit = max(1, min(100, (int) $request->query('limit', 40)));
        $afterId = $request->query('after_id');
        $beforeId = $request->query('before_id');

        // Reconnect gap-sync mode: fetch missed messages strictly newer than after_id
        if (is_numeric($afterId) && (int) $afterId > 0) {
            $messages = $conversation->messages()
                ->with('sender:id,name,avatar_path')
                ->where('id', '>', (int) $afterId)
                ->orderBy('id', 'asc')
                ->limit(100)
                ->get();

            return response()->json([
                'data' => $messages->map(fn (Message $m) => $m->toBroadcastPayload())->values(),
                'meta' => [
                    'mode' => 'after',
                    'has_more' => false,
                ],
            ]);
        }

        // Standard paginated history mode (returns chronological oldest -> newest)
        $query = $conversation->messages()
            ->with('sender:id,name,avatar_path')
            ->orderBy('id', 'desc');

        if (is_numeric($beforeId) && (int) $beforeId > 0) {
            $query->where('id', '<', (int) $beforeId);
        }

        $rows = $query->limit($limit + 1)->get();
        $hasMore = $rows->count() > $limit;

        $messages = $rows->take($limit)->reverse()->values();

        return response()->json([
            'data' => $messages->map(fn (Message $m) => $m->toBroadcastPayload())->values(),
            'meta' => [
                'mode' => 'history',
                'has_more' => $hasMore,
                'oldest_id' => $messages->first()?->id,
                'newest_id' => $messages->last()?->id,
            ],
        ]);
    }

    public function store(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();

        if (!$conversation->hasParticipant((int) $user->id)) {
            abort(403, 'You are not a participant in this conversation.');
        }

        if ($conversation->isLocked()) {
            return response()->json([
                'message' => 'This conversation is closed and no longer accepts new messages.',
                'code' => 'CONVERSATION_LOCKED',
            ], 422);
        }

        $validated = $request->validate([
            'body' => ['nullable', 'string', 'max:2000', 'required_without:attachment'],
            'attachment' => ['nullable', 'file', 'image', 'mimes:jpeg,jpg,png,webp', 'max:5120'],
            'client_uuid' => ['nullable', 'uuid'],
        ]);

        $body = isset($validated['body']) ? trim($validated['body']) : null;
        if ($body === '') {
            $body = null;
        }

        if ($body === null && !$request->hasFile('attachment')) {
            return response()->json([
                'message' => 'Message body or photo attachment is required.',
            ], 422);
        }

        $clientUuid = $validated['client_uuid'] ?? null;

        // Idempotency guard against weak-4G retries
        if ($clientUuid !== null) {
            $existing = Message::query()
                ->with('sender:id,name,avatar_path')
                ->where('conversation_id', $conversation->id)
                ->where('client_uuid', $clientUuid)
                ->first();

            if ($existing) {
                return response()->json([
                    'data' => $existing->toBroadcastPayload(),
                    'duplicate' => true,
                ], 200);
            }
        }

        $attachmentPath = null;
        $attachmentMime = null;

        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $attachmentPath = Storage::disk('private')->putFile(
                "chat-attachments/{$conversation->id}",
                $file
            );
            $attachmentMime = $file->getMimeType() ?: 'image/jpeg';
        }

        try {
            $message = DB::transaction(function () use ($conversation, $user, $body, $attachmentPath, $attachmentMime, $clientUuid) {
                $msg = Message::create([
                    'conversation_id' => $conversation->id,
                    'sender_id' => $user->id,
                    'body' => $body,
                    'attachment_path' => $attachmentPath,
                    'attachment_mime' => $attachmentMime,
                    'client_uuid' => $clientUuid,
                ]);

                $preview = $body !== null
                    ? Str::limit($body, 140)
                    : '[Photo]';

                $conversation->update([
                    'last_message_at' => $msg->created_at,
                    'last_message_preview' => $preview,
                ]);

                return $msg;
            });
        } catch (QueryException $e) {
            if ($attachmentPath) {
                Storage::disk('private')->delete($attachmentPath);
            }

            // Handle simultaneous double-tap race on (conversation_id, client_uuid)
            if ($clientUuid !== null && in_array((string) $e->getCode(), ['23505', '23000'], true)) {
                $existing = Message::query()
                    ->with('sender:id,name,avatar_path')
                    ->where('conversation_id', $conversation->id)
                    ->where('client_uuid', $clientUuid)
                    ->first();

                if ($existing) {
                    return response()->json([
                        'data' => $existing->toBroadcastPayload(),
                        'duplicate' => true,
                    ], 200);
                }
            }

            throw $e;
        }

        $message->load('sender:id,name,avatar_path');
        $recipientId = $conversation->recipientIdFor((int) $user->id);

        // Real-time WebSocket push (non-blocking so a Pusher hiccup never breaks DB persistence)
        try {
            broadcast(new MessageSent($message, $recipientId))->toOthers();
        } catch (\Throwable $e) {
            Log::warning("Chat broadcast failed [Conversation #{$conversation->id}]: " . $e->getMessage());
        }

        // Background push alert via Expo Push API
        $pushBody = $body !== null ? Str::limit($body, 110) : 'Sent a photo';
        SendExpoPushJob::dispatch(
            userId: $recipientId,
            title: $user->name,
            body: $pushBody,
            data: [
                'type' => 'chat_message',
                'conversation_id' => $conversation->id,
                'conversation_type' => $conversation->type,
                'consultation_id' => $conversation->consultation_id,
                'part_id' => $conversation->part_id,
            ],
            channelId: 'chat-messages',
        );

        return response()->json([
            'data' => $message->toBroadcastPayload(),
        ], 201);
    }

    public function attachment(Request $request, Conversation $conversation, Message $message): StreamedResponse
    {
        $this->authorize('view', $conversation);

        abort_unless((int) $message->conversation_id === (int) $conversation->id, 404);
        abort_unless($message->hasAttachment(), 404);

        /** @var FilesystemAdapter $storage */
        $storage = Storage::disk('private');
        abort_unless($storage->exists($message->attachment_path), 404);

        return $storage->response($message->attachment_path);
    }
}