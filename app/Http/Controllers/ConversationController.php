<?php

namespace App\Http\Controllers;

use App\Models\Consultation;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Part;
use App\Models\Seller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ConversationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user =$request->user();
        $type =$request->query('type');

        $query = Conversation::query()
            ->forUser((int) $user->id)
            ->with([
                'rider:id,name,avatar_path',
                'counterpart:id,name,avatar_path',
                'consultation:id,status,consultation_type,issue_description,updated_at',
                'seller:id,user_id,shop_name,is_official_store',
                'part:id,part_name,price,status',
            ])
            ->withCount([
                'messages as unread_count' => fn ($q) =>$q
                    ->where('sender_id', '!=', $user->id)
                    ->whereNull('read_at'),
            ])
            ->orderByRaw('COALESCE(last_message_at, created_at) DESC');

        if (in_array($type, [Conversation::TYPE_CONSULTATION, Conversation::TYPE_MARKETPLACE], true)) {
            $query->where('type',$type);
        }

        /** @var \Illuminate\Database\Eloquent\Collection<int, Conversation> $conversations */
        $conversations =$query->get();

        return response()->json([
            'data' => $conversations->map(fn (Conversation $c) =>$this->formatConversation($c, (int)$user->id))->values(),
            'meta' => [
                'unread_total' => $this->countTotalUnread((int)$user->id),
            ],
        ]);
    }

    public function show(Request $request, Conversation$conversation): JsonResponse
    {
        $this->authorize('view',$conversation);

        $conversation->load([
            'rider:id,name,avatar_path',
            'counterpart:id,name,avatar_path',
            'consultation:id,status,consultation_type,issue_description,updated_at',
            'seller:id,user_id,shop_name,is_official_store',
            'part:id,part_name,price,status',
        ]);

        $conversation->unread_count = Message::query()
            ->where('conversation_id', $conversation->id)
            ->where('sender_id', '!=', $request->user()->id)
            ->whereNull('read_at')
            ->count();

        return response()->json([
            'data' => $this->formatConversation($conversation, (int)$request->user()->id),
        ]);
    }

    public function openForConsultation(Request $request, Consultation$consultation): JsonResponse
    {
        $user = $request->user();$consultation->loadMissing('mechanic');

        if (!$consultation->mechanic || !$consultation->mechanic->user_id) {
            return response()->json([
                'message' => 'No mechanic is assigned to this consultation yet.',
            ], 422);
        }

        $riderId = (int)$consultation->user_id;
        $mechanicUserId = (int)$consultation->mechanic->user_id;

        if ((int) $user->id !==$riderId && (int) $user->id !==$mechanicUserId) {
            abort(403, 'You are not a participant in this consultation.');
        }

        if ($riderId ===$mechanicUserId) {
            return response()->json([
                'message' => 'You cannot start a conversation with yourself.',
            ], 422);
        }

        $conversation = Conversation::query()->firstOrCreate(
            [
                'type' => Conversation::TYPE_CONSULTATION,
                'consultation_id' => $consultation->id,
            ],
            [
                'rider_id' => $riderId,
                'counterpart_user_id' => $mechanicUserId,
            ]
        );

        // Sync counterpart if an admin reassigned this consultation in God Mode
        if ((int) $conversation->counterpart_user_id !==$mechanicUserId) {
            $conversation->update(['counterpart_user_id' =>$mechanicUserId]);
        }

        $conversation->load([
            'rider:id,name,avatar_path',
            'counterpart:id,name,avatar_path',
            'consultation:id,status,consultation_type,issue_description,updated_at',
        ]);

        $conversation->unread_count = Message::query()
            ->where('conversation_id', $conversation->id)
            ->where('sender_id', '!=', $user->id)
            ->whereNull('read_at')
            ->count();

        return response()->json([
            'data' => $this->formatConversation($conversation, (int)$user->id),
        ], $conversation->wasRecentlyCreated ? 201 : 200);
    }

    public function openForMarketplace(Request $request): JsonResponse
    {
        $validated =$request->validate([
            'part_id' => ['nullable', 'integer', 'exists:parts,id'],
            'seller_id' => ['required_without:part_id', 'nullable', 'integer', 'exists:sellers,id'],
        ]);

        $user = $request->user();$part = null;

        if (!empty($validated['part_id'])) {
            $part = Part::with('seller')->findOrFail($validated['part_id']);
            $seller =$part->seller;
        } else {
            $seller = Seller::findOrFail($validated['seller_id']);
        }

        if (!$seller || !$seller->user_id) {
            return response()->json([
                'message' => 'This seller cannot receive messages right now.',
            ], 422);
        }

        if ((int) $seller->user_id === (int)$user->id) {
            return response()->json([
                'message' => 'You cannot message your own listing or shop.',
            ], 422);
        }

        $conversation = Conversation::query()->firstOrCreate(
            [
                'type' => Conversation::TYPE_MARKETPLACE,
                'rider_id' => (int) $user->id,
                'seller_id' => $seller->id,
                'part_id' => $part?->id,
            ],
            [
                'counterpart_user_id' => (int) $seller->user_id,
            ]
        );

        $conversation->load([
            'rider:id,name,avatar_path',
            'counterpart:id,name,avatar_path',
            'seller:id,user_id,shop_name,is_official_store',
            'part:id,part_name,price,status',
        ]);

        $conversation->unread_count = Message::query()
            ->where('conversation_id', $conversation->id)
            ->where('sender_id', '!=', $user->id)
            ->whereNull('read_at')
            ->count();

        return response()->json([
            'data' => $this->formatConversation($conversation, (int)$user->id),
        ], $conversation->wasRecentlyCreated ? 201 : 200);
    }

    public function markRead(Request $request, Conversation$conversation): JsonResponse
    {
        $this->authorize('markRead',$conversation);

        $userId = (int)$request->user()->id;

        $updated = Message::query()
            ->where('conversation_id', $conversation->id)
            ->where('sender_id', '!=', $userId)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json([
            'message' => 'Conversation marked as read.',
            'data' => [
                'updated_count' => $updated,
                'unread_total' => $this->countTotalUnread($userId),
            ],
        ]);
    }

    private function countTotalUnread(int $userId): int
    {
        return Message::query()
            ->where('sender_id', '!=', $userId)
            ->whereNull('read_at')
            ->whereHas('conversation', fn ($q) => $q->forUser($userId))
            ->count();
    }

    private function formatConversation(Conversation $conversation, int$viewerId): array
    {
        $viewerIsRider = (int) $conversation->rider_id ===$viewerId;
        $otherUser =$viewerIsRider ? $conversation->counterpart :$conversation->rider;

        if ($conversation->type === Conversation::TYPE_CONSULTATION) {
            $roleLabel =$viewerIsRider ? 'Mechanic' : 'Rider';
            $context = [
                'title' => $conversation->consultation
                    ? "SOS Job #{$conversation->consultation->id}"
                    : 'Consultation',
                'subtitle' => $conversation->consultation?->issue_description,
                'status' => $conversation->consultation?->status,
            ];
        } else {
            $roleLabel =$viewerIsRider
                ? ($conversation->seller?->is_official_store ? 'Partner Shop' : 'Rider Seller')
                : 'Buyer';
            $context = [
                'title' => $conversation->part?->part_name
                    ?? $conversation->seller?->shop_name
                    ?? 'Marketplace Inquiry',
                'subtitle' => $conversation->seller?->shop_name,
                'status' => $conversation->part?->status,
                'price' => $conversation->part?->price !== null ? (float) $conversation->part->price : null,
            ];
        }

        return [
            'id' => $conversation->id,
            'type' => $conversation->type,
            'consultation_id' => $conversation->consultation_id,
            'seller_id' => $conversation->seller_id,
            'part_id' => $conversation->part_id,
            'other_participant' => $otherUser ? [
                'id' => $otherUser->id,
                'name' => $otherUser->name,
                'avatar_path' => $otherUser->avatar_path,
                'role_label' => $roleLabel,
            ] : null,
            'context' => $context,
            'last_message_preview' => $conversation->last_message_preview,
            'last_message_at' => $conversation->last_message_at?->toIso8601String(),
            'unread_count' => (int) ($conversation->unread_count ?? 0),
            'is_locked' => $conversation->isLocked(),
            'created_at' => $conversation->created_at?->toIso8601String(),
        ];
    }
}