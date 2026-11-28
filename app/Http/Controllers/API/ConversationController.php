<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Models\ParentGuardian;
use App\Services\ConversationMessageNotificationService;
use App\Support\ChatSchema;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ConversationController extends Controller
{
    public function __construct(
        protected ConversationMessageNotificationService $messageNotifications
    ) {}
    public function index(Request $request)
    {
        $businessId = $request->get('business_id');
        $authenticatedUser = $request->get('authenticated_user');
        
        // Check if authenticated user is a parent
        $isParent = $authenticatedUser instanceof ParentGuardian;
        
        // Get the User record - if authenticated user is ParentGuardian, find/create corresponding User
        $user = $this->getUserForConversation($authenticatedUser, $businessId);
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Unable to find user account for conversations.',
            ], 404);
        }

        $perPage = (int) $request->query('per_page', 25);
        $perPage = $perPage > 0 ? min($perPage, 100) : 25;

        try {
        $linkedIds = $this->linkedUserIds($user);

        $conversationsQuery = Conversation::query()
            ->with([
                'users:id,name,email,profile_photo_path',
                'latestMessage' => function ($query) {
                    $query->with('sender:id,name,email,profile_photo_path');
                },
            ])
            ->where('business_id', $businessId)
            ->whereHas('participants', function ($query) use ($linkedIds) {
                $query->whereIn('user_id', $linkedIds)->where('is_active', true);
            });

        // Parents can see group chats they belong to, but 1:1 chats only with staff
        if ($isParent) {
            $conversationsQuery->where(function ($query) use ($linkedIds, $businessId) {
                $query->where('type', 'group')
                    ->orWhereDoesntHave('users', function ($subQuery) use ($linkedIds, $businessId) {
                        $subQuery->whereNotIn('users.id', $linkedIds)
                            ->whereExists(function ($exists) use ($businessId) {
                                $exists->select(DB::raw(1))
                                    ->from('parent_guardians')
                                    ->where('business_id', $businessId)
                                    ->whereColumn(DB::raw('LOWER(TRIM(parent_guardians.email))'), DB::raw('LOWER(TRIM(users.email))'));
                            });
                    });
            });
        }

        $conversations = $conversationsQuery
            ->orderByDesc('last_message_at')
            ->orderByDesc('updated_at')
            ->paginate($perPage);

        $conversations->getCollection()->transform(function (Conversation $conversation) use ($user) {
            try {
                return $this->transformConversation($conversation, $user);
            } catch (Throwable $e) {
                Log::error('Failed to transform conversation', [
                    'conversation_id' => $conversation->id,
                    'message' => $e->getMessage(),
                ]);

                return null;
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Conversations fetched successfully.',
            'data' => [
                'conversations' => array_values(array_filter($conversations->items())),
                'pagination' => [
                    'current_page' => $conversations->currentPage(),
                    'per_page' => $conversations->perPage(),
                    'total' => $conversations->total(),
                    'last_page' => $conversations->lastPage(),
                    'has_more' => $conversations->hasMorePages(),
                ],
            ],
        ]);
        } catch (Throwable $e) {
            Log::error('Failed to load conversations', ['message' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to load conversations. Please try again.',
            ], 500);
        }
    }

    /**
     * List staff members for messaging (for parents: search and start conversation with staff).
     */
    public function staffForMessaging(Request $request)
    {
        $businessId = $request->get('business_id');

        $authenticatedUser = $request->get('authenticated_user');

        $query = User::query()
            ->select('users.id', 'users.name', 'users.email', 'users.profile_photo_path')
            ->where('users.business_id', $businessId)
            ->where('users.status', 'active')
            ->when($authenticatedUser instanceof User, function ($builder) use ($authenticatedUser) {
                $builder->where('users.id', '!=', $authenticatedUser->id);
            })
            ->whereNotExists(function ($subQuery) use ($businessId) {
                $subQuery->select(DB::raw(1))
                    ->from('parent_guardians')
                    ->where('parent_guardians.business_id', $businessId)
                    ->whereColumn(DB::raw('LOWER(TRIM(parent_guardians.email))'), DB::raw('LOWER(TRIM(users.email))'));
            });

        if ($search = $request->query('search')) {
            $search = trim($search);
            $query->where(function ($q) use ($search) {
                $q->where('users.name', 'like', "%{$search}%")
                    ->orWhere('users.email', 'like', "%{$search}%");
            });
        }

        $perPage = (int) $request->query('per_page', 50);
        $perPage = $perPage > 0 ? min($perPage, 100) : 50;

        $staff = $query->orderBy('users.name')->paginate($perPage);

        $staff->getCollection()->transform(function (User $u) {
            return [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'avatar_url' => $u->profile_photo_path ? \Storage::url($u->profile_photo_path) : null,
            ];
        });

        return response()->json([
            'success' => true,
            'message' => 'Staff list retrieved successfully.',
            'data' => [
                'staff' => $staff->items(),
                'pagination' => [
                    'current_page' => $staff->currentPage(),
                    'per_page' => $staff->perPage(),
                    'total' => $staff->total(),
                    'last_page' => $staff->lastPage(),
                    'has_more' => $staff->hasMorePages(),
                ],
            ],
        ]);
    }

    public function messages(Request $request, Conversation $conversation)
    {
        $businessId = $request->get('business_id');
        $authenticatedUser = $request->get('authenticated_user');
        
        // Get the User record - if authenticated user is ParentGuardian, find/create corresponding User
        $user = $this->getUserForConversation($authenticatedUser, $businessId);
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Unable to find user account for conversations.',
            ], 404);
        }

        if ($this->deniesConversation($conversation, $user, $businessId)) {
            return response()->json([
                'success' => false,
                'message' => 'Access denied.',
            ], 403);
        }

        $perPage = (int) $request->query('per_page', 50);
        $perPage = $perPage > 0 ? min($perPage, 100) : 50;

        try {
        $messagesQuery = $conversation->messages()->with($this->messageRelations());

        $pivot = $this->participantRecord($conversation, $user);
        if ($pivot && ChatSchema::has('conversation_participants', 'cleared_at') && $pivot->cleared_at !== null) {
            $messagesQuery->where('messages.created_at', '>', $pivot->cleared_at);
        }

        $search = trim((string) $request->query('q', ''));
        if ($search !== '') {
            $messagesQuery->where('content', 'like', '%'.$search.'%');
        }

        $total = (clone $messagesQuery)->reorder()->count();
        $messages = (clone $messagesQuery)
            ->reorder()
            ->orderByDesc('messages.id')
            ->limit($perPage)
            ->get()
            ->sortBy('id')
            ->values();

        $messageItems = $messages
            ->reject(fn (Message $message) => $message->isHiddenFor((int) $user->id))
            ->map(fn (Message $message) => $this->transformMessage($message, $user))
            ->values()
            ->all();

        // Mark messages as read for this user
        $this->markMessagesAsRead($conversation, $user);

        return response()->json([
            'success' => true,
            'message' => 'Messages fetched successfully.',
            'data' => [
                'messages' => $messageItems,
                'pagination' => [
                    'current_page' => 1,
                    'per_page' => $perPage,
                    'total' => $total,
                    'last_page' => 1,
                    'has_more' => $total > $messages->count(),
                ],
            ],
        ]);
        } catch (Throwable $e) {
            Log::error('Failed to load conversation messages', [
                'conversation_id' => $conversation->id,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to load messages. Please try again.',
            ], 500);
        }
    }

    public function storeMessage(Request $request, Conversation $conversation)
    {
        $businessId = $request->get('business_id');
        $authenticatedUser = $request->get('authenticated_user');
        
        // Get the User record - if authenticated user is ParentGuardian, find/create corresponding User
        $user = $this->getUserForConversation($authenticatedUser, $businessId);
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Unable to find user account for conversations.',
            ], 404);
        }

        if ($this->deniesConversation($conversation, $user, $businessId)) {
            return response()->json([
                'success' => false,
                'message' => 'Access denied.',
            ], 403);
        }

        $validated = $request->validate([
            'content' => 'nullable|string|max:2000',
            'type' => 'nullable|string|in:text,image,video,file',
            'attachment' => 'nullable|file|max:51200',
            'reply_to_id' => 'nullable|integer|exists:messages,id',
        ]);

        if (! empty($validated['reply_to_id'])) {
            $reply = Message::query()
                ->where('conversation_id', $conversation->id)
                ->whereKey($validated['reply_to_id'])
                ->first();
            if (! $reply) {
                return response()->json([
                    'success' => false,
                    'message' => 'The message you are replying to was not found.',
                ], 422);
            }
        }

        // Ensure either content or attachment is provided
        if (empty($validated['content']) && !$request->hasFile('attachment')) {
            return response()->json([
                'success' => false,
                'message' => 'Either message content or attachment is required.',
            ], 422);
        }

        $message = null;
        $attachmentPath = null;
        $attachmentName = null;
        $attachmentSize = null;

        // Handle file upload
        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $classified = $this->classifyAttachment($file);
            if (! $classified['ok']) {
                return response()->json([
                    'success' => false,
                    'message' => 'That file type is not supported. Send a photo, video, or document.',
                ], 422);
            }

            $attachmentName = $file->getClientOriginalName();
            $attachmentSize = $file->getSize();
            $validated['type'] = $classified['kind'];
            $attachmentPath = $file->store($classified['folder'], 'public');
        }

        $actor = $this->actingParticipantUser($conversation, $user);

        try {
        DB::transaction(function () use ($conversation, $actor, &$message, $validated, $attachmentPath, $attachmentName, $attachmentSize) {
            $messagePayload = [
                'sender_id' => $actor->id,
                'content' => $validated['content'] ?? '',
                'type' => $validated['type'] ?? 'text',
                'attachment_path' => $attachmentPath,
                'attachment_name' => $attachmentName,
                'attachment_size' => $attachmentSize,
                'is_read' => false,
            ];
            if (ChatSchema::has('messages', 'reply_to_id')) {
                $messagePayload['reply_to_id'] = $validated['reply_to_id'] ?? null;
            }
            $message = $conversation->messages()->create($messagePayload);

            $conversation->update(['last_message_at' => now()]);

            // Update sender participant last_read_at so their message shows as read immediately
            $participant = $conversation->participants()->where('user_id', $actor->id)->first();
            if ($participant) {
                $participant->update(['last_read_at' => now()]);
            }
        });

        if (!$message) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to create message.',
            ], 500);
        }

        $message->load($this->messageRelations());

        $this->notifyNewMessage($conversation, $message, $actor);

        return response()->json([
            'success' => true,
            'message' => 'Message sent successfully.',
            'data' => [
                'message' => $this->transformMessage($message, $user),
                'conversation' => $this->transformConversation($conversation->fresh(['latestMessage.sender', 'users']), $user),
            ],
        ], 201);
        } catch (Throwable $e) {
            Log::error('Failed to send conversation message', [
                'conversation_id' => $conversation->id,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to send that message. Please try again.',
            ], 500);
        }
    }

    public function store(Request $request)
    {
        try {
            $businessId = $request->get('business_id');
            $authenticatedUser = $request->get('authenticated_user');
            
            // Get the User record - if authenticated user is ParentGuardian, find/create corresponding User
            $user = $this->getUserForConversation($authenticatedUser, $businessId);
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unable to find user account for conversations.',
                ], 404);
            }

            $validated = $request->validate([
                'participant_ids' => 'nullable|array',
                'participant_ids.*' => 'required|integer|exists:users,id',
                'parent_email' => 'nullable|email',
                'parent_emails' => 'nullable|array',
                'parent_emails.*' => 'email',
                'type' => 'nullable|string|in:direct,group',
                'title' => 'nullable|string|max:255',
                'description' => 'nullable|string|max:1000',
                'message_content' => 'nullable|string|max:2000',
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Error in ConversationController@store: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);
            return response()->json([
                'success' => false,
                'message' => 'An error occurred while creating the conversation.',
            ], 500);
        }

        try {
        $participantIds = $validated['participant_ids'] ?? [];

        $parentEmails = $validated['parent_emails'] ?? [];
        if (! empty($validated['parent_email'])) {
            $parentEmails[] = $validated['parent_email'];
        }

        foreach (array_unique($parentEmails) as $rawParentEmail) {
            $resolved = $this->appendParentParticipant((string) $rawParentEmail, $businessId, $participantIds);
            if ($resolved instanceof JsonResponse) {
                return $resolved;
            }
        }

        if (empty($participantIds)) {
            return response()->json([
                'success' => false,
                'message' => 'At least one participant is required.',
            ], 422);
        }
        $conversationType = $validated['type'] ?? 'direct';

        // Add current user to participants if not already included
        if (!in_array($user->id, $participantIds)) {
            $participantIds[] = $user->id;
        }
        $participantIds = array_values(array_unique($participantIds));

        if ($conversationType === 'group') {
            if ($authenticatedUser instanceof ParentGuardian) {
                return response()->json([
                    'success' => false,
                    'message' => 'Only school staff can create group chats.',
                ], 403);
            }

            if (empty($validated['title'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'A group name is required.',
                ], 422);
            }

            if (count($participantIds) < 2) {
                return response()->json([
                    'success' => false,
                    'message' => 'Select at least one other member for the group.',
                ], 422);
            }
        }

        // For direct conversations, check if one already exists
        if ($conversationType === 'direct' && count($participantIds) === 2) {
            $existingConversation = Conversation::where('type', 'direct')
                ->where('business_id', $businessId)
                ->whereHas('users', function ($query) use ($participantIds) {
                    $query->whereIn('users.id', $participantIds);
                })
                ->withCount(['users' => function ($query) use ($participantIds) {
                    $query->whereIn('users.id', $participantIds);
                }])
                ->having('users_count', count($participantIds))
                ->first();

            if ($existingConversation) {
                // If there's a message to send, send it to the existing conversation
                if (!empty($validated['message_content'])) {
                    $message = $existingConversation->messages()->create([
                        'sender_id' => $user->id,
                        'content' => $validated['message_content'],
                        'type' => 'text',
                        'is_read' => false,
                    ]);

                    $existingConversation->update(['last_message_at' => now()]);

                    $existingConversation->load(['users:id,name,email,profile_photo_path', 'latestMessage.sender:id,name,email,profile_photo_path']);

                    $this->notifyNewMessage($existingConversation, $message, $user);

                    return response()->json([
                        'success' => true,
                        'message' => 'Message sent to existing conversation.',
                        'data' => [
                            'conversation' => $this->transformConversation($existingConversation, $user),
                            'message' => $this->transformMessage($message, $user),
                        ],
                    ]);
                }

                $existingConversation->load(['users:id,name,email,profile_photo_path', 'latestMessage.sender:id,name,email,profile_photo_path']);

                return response()->json([
                    'success' => true,
                    'message' => 'Conversation already exists.',
                    'data' => [
                        'conversation' => $this->transformConversation($existingConversation, $user),
                    ],
                ]);
            }
        }

        // Create new conversation
        DB::beginTransaction();
        try {
            $conversationPayload = [
                'type' => $conversationType,
                'title' => $validated['title'] ?? null,
                'business_id' => $businessId,
                'created_by' => $user->id,
                'last_message_at' => !empty($validated['message_content']) ? now() : null,
            ];
            if (ChatSchema::has('conversations', 'description')) {
                $conversationPayload['description'] = $validated['description'] ?? null;
            }

            $conversation = Conversation::create($conversationPayload);

            // Add participants
            foreach ($participantIds as $participantId) {
                $pivot = [
                    'joined_at' => now(),
                    'is_active' => true,
                    'last_read_at' => $participantId === $user->id ? now() : null,
                ];
                if (ChatSchema::has('conversation_participants', 'is_admin')) {
                    $pivot['is_admin'] = $conversationType === 'group' && (int) $participantId === (int) $user->id;
                }
                $conversation->users()->attach($participantId, $pivot);
            }

            // Send initial message if provided
            $message = null;
            if (!empty($validated['message_content'])) {
                $message = $conversation->messages()->create([
                    'sender_id' => $user->id,
                    'content' => $validated['message_content'],
                    'type' => 'text',
                    'is_read' => false,
                ]);
            }

            DB::commit();

            $conversation->load(['users:id,name,email,profile_photo_path', 'latestMessage.sender:id,name,email,profile_photo_path']);

            if ($message) {
                $this->notifyNewMessage($conversation, $message, $user);
            }

            $responseData = [
                'success' => true,
                'message' => $message ? 'Conversation created and message sent.' : 'Conversation created successfully.',
                'data' => [
                    'conversation' => $this->transformConversation($conversation, $user),
                ],
            ];

            if ($message) {
                $responseData['data']['message'] = $this->transformMessage($message, $user);
            }

            return response()->json($responseData, 201);
        } catch (\Illuminate\Database\QueryException $e) {
            DB::rollBack();
            Log::error('Database error creating conversation: ' . $e->getMessage(), [
                'user_id' => $user->id,
                'business_id' => $businessId,
                'participant_ids' => $participantIds,
                'error' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to create conversation due to a database error. Please try again.',
            ], 500);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to create conversation: ' . $e->getMessage(), [
                'user_id' => $user->id,
                'business_id' => $businessId,
                'participant_ids' => $participantIds,
                'error' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to create conversation. Please try again.',
            ], 500);
        }
        } catch (Throwable $e) {
            Log::error('Failed to create conversation: '.$e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to create conversation. Please try again.',
            ], 500);
        }
    }

    public function markAsRead(Request $request, Conversation $conversation)
    {
        $businessId = $request->get('business_id');
        $authenticatedUser = $request->get('authenticated_user');
        
        // Get the User record - if authenticated user is ParentGuardian, find/create corresponding User
        $user = $this->getUserForConversation($authenticatedUser, $businessId);
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Unable to find user account for conversations.',
            ], 404);
        }

        if ($this->deniesConversation($conversation, $user, $businessId)) {
            return response()->json([
                'success' => false,
                'message' => 'Access denied.',
            ], 403);
        }

        $this->markMessagesAsRead($conversation, $user);

        return response()->json([
            'success' => true,
            'message' => 'Conversation marked as read.',
        ]);
    }

    /**
     * Clear chat for the current user. Hides all messages before now for this user only;
     * the other participant still sees the full thread. New messages will still appear.
     */
    public function clear(Request $request, Conversation $conversation)
    {
        $businessId = $request->get('business_id');
        $authenticatedUser = $request->get('authenticated_user');

        $user = $this->getUserForConversation($authenticatedUser, $businessId);
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Unable to find user account for conversations.',
            ], 404);
        }

        if ($this->deniesConversation($conversation, $user, $businessId)) {
            return response()->json([
                'success' => false,
                'message' => 'Access denied.',
            ], 403);
        }

        if (! ChatSchema::has('conversation_participants', 'cleared_at')) {
            return response()->json([
                'success' => false,
                'message' => 'Unable to clear this chat right now.',
            ], 422);
        }

        $conversation->participants()
            ->whereIn('user_id', $this->linkedUserIds($user))
            ->update(['cleared_at' => now()]);

        return response()->json([
            'success' => true,
            'message' => 'Chat cleared. Messages are hidden for you only.',
        ]);
    }

    public function destroyMessage(Request $request, Conversation $conversation, Message $message)
    {
        $businessId = $request->get('business_id');
        $authenticatedUser = $request->get('authenticated_user');

        $user = $this->getUserForConversation($authenticatedUser, $businessId);
        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Unable to find user account for conversations.',
            ], 404);
        }

        if ($this->deniesConversation($conversation, $user, $businessId)) {
            return response()->json([
                'success' => false,
                'message' => 'Access denied.',
            ], 403);
        }

        if ((int) $message->conversation_id !== (int) $conversation->id) {
            return response()->json([
                'success' => false,
                'message' => 'Message not found in this conversation.',
            ], 404);
        }

        $scope = $request->input('scope', 'everyone');

        if ($scope === 'me') {
            if (! ChatSchema::has('messages', 'hidden_for')) {
                return response()->json([
                    'success' => true,
                    'message' => 'Message deleted for you.',
                ]);
            }
            $hidden = array_map('intval', $message->hidden_for ?? []);
            $hidden[] = (int) $user->id;
            $message->update(['hidden_for' => array_values(array_unique($hidden))]);

            return response()->json([
                'success' => true,
                'message' => 'Message deleted for you.',
            ]);
        }

        if ((int) $message->sender_id !== (int) $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'You can only delete your own messages for everyone.',
            ], 403);
        }

        if ($message->attachment_path) {
            Storage::disk('public')->delete($message->attachment_path);
        }

        $message->delete();

        return response()->json([
            'success' => true,
            'message' => 'Message deleted.',
        ]);
    }

    public function show(Request $request, Conversation $conversation)
    {
        [$user, $error] = $this->conversationUserOrError($request, $conversation);
        if ($error) {
            return $error;
        }

        try {
            $conversation->load(['users:id,name,email,profile_photo_path', 'latestMessage.sender:id,name,email,profile_photo_path']);

            return response()->json([
                'success' => true,
                'data' => [
                    'conversation' => $this->transformConversation($conversation, $user, true),
                ],
            ]);
        } catch (Throwable $e) {
            Log::error('Failed to load conversation', [
                'conversation_id' => $conversation->id,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to load this conversation. Please try again.',
            ], 500);
        }
    }

    public function update(Request $request, Conversation $conversation)
    {
        [$user, $error] = $this->conversationUserOrError($request, $conversation);
        if ($error) {
            return $error;
        }

        if ($conversation->type !== 'group' || ! $this->participantIsAdmin($conversation, $user)) {
            return response()->json([
                'success' => false,
                'message' => 'Only group admins can update this chat.',
            ], 403);
        }

        $validated = $request->validate([
            'title' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:1000',
        ]);

        $payload = array_filter($validated, fn ($value) => $value !== null);
        if (! ChatSchema::has('conversations', 'description')) {
            unset($payload['description']);
        }
        if ($payload !== []) {
            $conversation->update($payload);
        }

        return response()->json([
            'success' => true,
            'message' => 'Group updated.',
            'data' => [
                'conversation' => $this->transformConversation($conversation->fresh(['users', 'latestMessage.sender']), $user, true),
            ],
        ]);
    }

    public function addMembers(Request $request, Conversation $conversation)
    {
        [$user, $error] = $this->conversationUserOrError($request, $conversation);
        if ($error) {
            return $error;
        }

        if ($conversation->type !== 'group' || ! $this->participantIsAdmin($conversation, $user)) {
            return response()->json([
                'success' => false,
                'message' => 'Only group admins can add members.',
            ], 403);
        }

        $validated = $request->validate([
            'participant_ids' => 'nullable|array',
            'participant_ids.*' => 'integer|exists:users,id',
            'parent_emails' => 'nullable|array',
            'parent_emails.*' => 'email',
            'make_admin' => 'nullable|boolean',
        ]);

        $participantIds = $validated['participant_ids'] ?? [];
        foreach ($validated['parent_emails'] ?? [] as $email) {
            $resolved = $this->appendParentParticipant((string) $email, (int) $request->get('business_id'), $participantIds);
            if ($resolved instanceof JsonResponse) {
                return $resolved;
            }
        }

        $participantIds = array_values(array_unique(array_filter($participantIds)));
        if ($participantIds === []) {
            return response()->json([
                'success' => false,
                'message' => 'Select at least one person to add.',
            ], 422);
        }

        $makeAdmin = (bool) ($validated['make_admin'] ?? false);
        foreach ($participantIds as $participantId) {
            $existing = $conversation->participants()->where('user_id', $participantId)->first();
            if ($existing) {
                $existing->update($this->participantWrite([
                    'is_active' => true,
                    'is_admin' => $makeAdmin ? true : (bool) $existing->is_admin,
                ]));
                continue;
            }
            $conversation->users()->attach($participantId, $this->participantWrite([
                'joined_at' => now(),
                'is_active' => true,
                'is_admin' => $makeAdmin,
            ]));
        }

        return response()->json([
            'success' => true,
            'message' => 'Members added.',
            'data' => [
                'conversation' => $this->transformConversation($conversation->fresh(['users', 'latestMessage.sender']), $user, true),
            ],
        ]);
    }

    public function removeMember(Request $request, Conversation $conversation, string $member)
    {
        [$actor, $error] = $this->conversationUserOrError($request, $conversation);
        if ($error) {
            return $error;
        }

        if ($conversation->type !== 'group' || ! $this->participantIsAdmin($conversation, $actor)) {
            return response()->json([
                'success' => false,
                'message' => 'Only group admins can remove members.',
            ], 403);
        }

        $memberIds = $this->resolveMemberUserIds($member);
        $memberIds = array_values(array_filter(
            $memberIds,
            fn ($id) => (int) $id !== (int) $actor->id
        ));

        if ($memberIds === []) {
            return response()->json([
                'success' => false,
                'message' => 'Leave the group instead of removing yourself.',
            ], 422);
        }

        $removed = $conversation->participants()->whereIn('user_id', $memberIds)->delete();

        if ($removed === 0) {
            return response()->json([
                'success' => false,
                'message' => 'That member is not in this group.',
            ], 404);
        }

        $conversation->unsetRelation('users');
        $conversation->unsetRelation('participants');

        return response()->json([
            'success' => true,
            'message' => 'Member removed.',
            'data' => [
                'conversation' => $this->transformConversation(
                    $conversation->fresh(['users', 'latestMessage.sender']),
                    $actor,
                    true
                ),
            ],
        ]);
    }

    public function leave(Request $request, Conversation $conversation)
    {
        [$user, $error] = $this->conversationUserOrError($request, $conversation);
        if ($error) {
            return $error;
        }

        $participant = $this->participantRecord($conversation, $user);
        if ($participant) {
            $wasAdmin = (bool) $participant->is_admin;
            $leftUserId = (int) $participant->user_id;
            $conversation->participants()->whereIn('user_id', $this->linkedUserIds($user))->delete();
            if ($wasAdmin && $conversation->type === 'group') {
                $nextAdmin = $conversation->participants()
                    ->where('is_active', true)
                    ->where('user_id', '!=', $leftUserId)
                    ->first();
                if ($nextAdmin && ! $nextAdmin->is_admin) {
                    $nextAdmin->update($this->participantWrite(['is_admin' => true]));
                }
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'You left the conversation.',
        ]);
    }

    public function mute(Request $request, Conversation $conversation)
    {
        [$user, $error] = $this->conversationUserOrError($request, $conversation);
        if ($error) {
            return $error;
        }

        $participant = $this->participantRecord($conversation, $user);
        if (! $participant) {
            return response()->json(['success' => false, 'message' => 'Access denied.'], 403);
        }

        if (! ChatSchema::has('conversation_participants', 'muted_at')) {
            return response()->json([
                'success' => false,
                'message' => 'Mute is not available yet.',
            ], 422);
        }

        $muted = $request->boolean('muted', $participant->muted_at === null);
        $participant->update(['muted_at' => $muted ? now() : null]);

        return response()->json([
            'success' => true,
            'message' => $muted ? 'Chat muted.' : 'Chat unmuted.',
            'data' => [
                'muted' => $muted,
                'conversation' => $this->transformConversation($conversation->fresh(['users', 'latestMessage.sender']), $user, true),
            ],
        ]);
    }

    public function updateMessage(Request $request, Conversation $conversation, Message $message)
    {
        [$user, $error] = $this->conversationUserOrError($request, $conversation, $message);
        if ($error) {
            return $error;
        }

        if ((int) $message->sender_id !== (int) $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'You can only edit your own messages.',
            ], 403);
        }

        $validated = $request->validate([
            'content' => 'required|string|max:2000',
        ]);

        $edit = ['content' => $validated['content']];
        if (ChatSchema::has('messages', 'edited_at')) {
            $edit['edited_at'] = now();
        }
        $message->update($edit);

        $message->load($this->messageRelations());

        return response()->json([
            'success' => true,
            'message' => 'Message updated.',
            'data' => [
                'message' => $this->transformMessage($message, $user),
            ],
        ]);
    }

    public function react(Request $request, Conversation $conversation, Message $message)
    {
        [$user, $error] = $this->conversationUserOrError($request, $conversation, $message);
        if ($error) {
            return $error;
        }

        $validated = $request->validate([
            'emoji' => 'required|string|max:16',
        ]);

        if (! ChatSchema::has('messages', 'reactions')) {
            return response()->json([
                'success' => false,
                'message' => 'Reactions are not available yet.',
            ], 422);
        }

        $emoji = $validated['emoji'];
        $reactions = $message->reactions ?? [];
        $userIds = array_map('intval', $reactions[$emoji] ?? []);
        if (in_array((int) $user->id, $userIds, true)) {
            $userIds = array_values(array_filter($userIds, fn ($id) => $id !== (int) $user->id));
        } else {
            $userIds[] = (int) $user->id;
        }
        if ($userIds === []) {
            unset($reactions[$emoji]);
        } else {
            $reactions[$emoji] = $userIds;
        }
        $message->update(['reactions' => $reactions]);

        return response()->json([
            'success' => true,
            'data' => [
                'message' => $this->transformMessage($message->fresh($this->messageRelations()), $user),
            ],
        ]);
    }

    public function pin(Request $request, Conversation $conversation, Message $message)
    {
        [$user, $error] = $this->conversationUserOrError($request, $conversation, $message);
        if ($error) {
            return $error;
        }

        if ($conversation->type === 'group' && ! $this->participantIsAdmin($conversation, $user)) {
            return response()->json([
                'success' => false,
                'message' => 'Only group admins can pin messages.',
            ], 403);
        }

        if (! ChatSchema::has('messages', 'is_pinned')) {
            return response()->json([
                'success' => false,
                'message' => 'Pinning is not available yet.',
            ], 422);
        }

        $pinned = $request->boolean('pinned', ! $message->is_pinned);
        if ($pinned) {
            $conversation->messages()->where('is_pinned', true)->update(['is_pinned' => false]);
        }
        $message->update(['is_pinned' => $pinned]);

        return response()->json([
            'success' => true,
            'message' => $pinned ? 'Message pinned.' : 'Message unpinned.',
            'data' => [
                'message' => $this->transformMessage($message->fresh($this->messageRelations()), $user),
            ],
        ]);
    }

    /**
     * Resolve a parent email to a users.id and append it to $participantIds.
     */
    protected function appendParentParticipant(string $parentEmail, int $businessId, array &$participantIds): ?JsonResponse
    {
        $parentEmail = strtolower(trim($parentEmail));
        if ($parentEmail === '') {
            return null;
        }

        $parent = ParentGuardian::whereRaw('LOWER(TRIM(email)) = ?', [$parentEmail])
            ->where('business_id', $businessId)
            ->first();

        if (! $parent) {
            $parentUser = User::whereRaw('LOWER(TRIM(email)) = ?', [$parentEmail])
                ->where('business_id', $businessId)
                ->first();

            if ($parentUser) {
                $participantIds[] = $parentUser->id;

                return null;
            }

            return response()->json([
                'success' => false,
                'message' => 'User not found with the provided email.',
            ], 404);
        }

        $parentEmailLower = strtolower(trim($parent->email));

        $parentUser = User::whereRaw('LOWER(TRIM(email)) = ?', [$parentEmailLower])
            ->where('business_id', $businessId)
            ->first();

        if (! $parentUser) {
            $parentUser = User::whereRaw('LOWER(TRIM(email)) = ?', [$parentEmailLower])->first();
        }

        if (! $parentUser) {
            try {
                $parentUser = User::create([
                    'name' => $parent->full_name,
                    'email' => $parent->email,
                    'business_id' => $businessId,
                    'status' => 'active',
                    'branch_id' => null,
                    'password' => '',
                ]);
            } catch (\Illuminate\Database\QueryException $e) {
                if ($e->getCode() == 23000) {
                    $parentUser = User::where('email', $parent->email)->first();
                    if (! $parentUser) {
                        return response()->json([
                            'success' => false,
                            'message' => 'Unable to create or find user account for parent.',
                            'error' => 'Database constraint violation',
                        ], 500);
                    }
                } else {
                    throw $e;
                }
            } catch (\Exception $e) {
                Log::error('Error creating user for parent in conversation: '.$e->getMessage(), [
                    'parent_email' => $parent->email,
                    'business_id' => $businessId,
                    'trace' => $e->getTraceAsString(),
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'Unable to create user account for parent.',
                ], 500);
            }
        }

        $participantIds[] = $parentUser->id;

        return null;
    }

    protected function transformConversation(Conversation $conversation, User $user, bool $detailed = false): array
    {
        $conversation->loadMissing(['users:id,name,email,profile_photo_path', 'latestMessage.sender:id,name,email,profile_photo_path']);

        $latestMessage = $conversation->latestMessage;
        $participant = $this->participantRecord($conversation, $user);
        $linkedIds = $this->linkedUserIds($user);
        $unreadQuery = $conversation->messages()
            ->whereNotIn('sender_id', $linkedIds)
            ->where('is_read', false);
        if ($participant && ChatSchema::has('conversation_participants', 'cleared_at') && $participant->cleared_at) {
            $unreadQuery->where('messages.created_at', '>', $participant->cleared_at);
        }
        $unreadCount = $unreadQuery->count();

        $pinned = null;
        if ($detailed && ChatSchema::has('messages', 'is_pinned')) {
            $pinned = $conversation->messages()
                ->where('is_pinned', true)
                ->with($this->messageRelations())
                ->latest('id')
                ->first();
        }

        return [
            'id' => $conversation->id,
            'uuid' => $conversation->uuid,
            'title' => $conversation->getDisplayName($user->id),
            'description' => $conversation->description,
            'type' => $conversation->type,
            'is_admin' => $this->participantIsAdmin($conversation, $user),
            'muted' => ChatSchema::has('conversation_participants', 'muted_at') && $participant && $participant->muted_at !== null,
            'last_message' => $latestMessage ? $this->transformMessage($latestMessage, $user) : null,
            'pinned_message' => $pinned ? $this->transformMessage($pinned, $user) : null,
            'unread_count' => $unreadCount,
            'last_message_at' => optional($conversation->last_message_at)->toIso8601String(),
            'participants' => $conversation->users
                ->filter(fn (User $participantUser) => $this->pivotFlagOn($participantUser->pivot->is_active ?? true))
                ->map(function (User $participantUser) use ($user, $conversation) {
                // Check if participant is a parent by checking if their email exists in ParentGuardian table
                // Use case-insensitive comparison and check both with and without business_id constraint
                // to handle edge cases where business_id might not match exactly
                $email = strtolower(trim($participantUser->email));
                $isParent = ParentGuardian::whereRaw('LOWER(TRIM(email)) = ?', [$email])
                    ->where('business_id', $participantUser->business_id)
                    ->exists();
                
                // If not found with business_id, try without it (fallback)
                if (!$isParent) {
                    $isParent = ParentGuardian::whereRaw('LOWER(TRIM(email)) = ?', [$email])
                        ->exists();
                }
                
                return [
                    'id' => $participantUser->id,
                    'name' => $participantUser->name,
                    'email' => $participantUser->email,
                    'avatar_url' => $participantUser->profile_photo_url,
                    'is_self' => $participantUser->id === $user->id,
                    'is_admin' => (bool) ($participantUser->pivot->is_admin ?? false)
                        || (int) $conversation->created_by === (int) $participantUser->id,
                    'type' => $isParent ? 'parent' : 'staff',
                ];
            })->values()->all(),
        ];
    }

    protected function transformMessage(Message $message, User $user): array
    {
        $data = [
            'id' => $message->id,
            'content' => $message->content,
            'type' => $message->type,
            'is_from_user' => in_array((int) $message->sender_id, $this->linkedUserIds($user), true),
            'is_read' => (bool) $message->is_read,
            'is_pinned' => (bool) $message->is_pinned,
            'edited_at' => optional($message->edited_at)->toIso8601String(),
            'reactions' => $message->reactions ?? (object) [],
            'read_at' => optional($message->read_at)->toIso8601String(),
            'created_at' => optional($message->created_at)->toIso8601String(),
            'sender' => $message->relationLoaded('sender') && $message->sender ? [
                'id' => $message->sender->id,
                'name' => $message->sender->name,
                'email' => $message->sender->email,
                'avatar_url' => $message->sender->profile_photo_url,
            ] : null,
            'reply_to' => $message->relationLoaded('replyTo') && $message->replyTo ? [
                'id' => $message->replyTo->id,
                'content' => $message->replyTo->content,
                'sender_name' => $message->replyTo->sender?->name,
            ] : null,
        ];

        // Add attachment info if present
        if ($message->attachment_path) {
            $data['attachment'] = [
                'path' => $message->attachment_path,
                'url' => asset('storage/' . $message->attachment_path),
                'name' => $message->attachment_name,
                'size' => $message->attachment_size,
            ];
        }

        return $data;
    }

    protected array $linkedUserIdCache = [];

    protected function linkedUserIds(User $user): array
    {
        if (isset($this->linkedUserIdCache[$user->id])) {
            return $this->linkedUserIdCache[$user->id];
        }

        $email = strtolower(trim((string) $user->email));
        $ids = $email === ''
            ? [(int) $user->id]
            : User::query()
                ->whereRaw('LOWER(TRIM(email)) = ?', [$email])
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

        if (! in_array((int) $user->id, $ids, true)) {
            $ids[] = (int) $user->id;
        }

        return $this->linkedUserIdCache[$user->id] = array_values(array_unique($ids));
    }

    protected function conversationUserOrError(Request $request, Conversation $conversation, ?Message $message = null): array
    {
        $businessId = $request->get('business_id');
        $authenticatedUser = $request->get('authenticated_user');
        $user = $this->getUserForConversation($authenticatedUser, $businessId);
        if (! $user) {
            return [null, response()->json([
                'success' => false,
                'message' => 'Unable to find user account for conversations.',
            ], 404)];
        }

        if ($this->deniesConversation($conversation, $user, $businessId)) {
            return [null, response()->json([
                'success' => false,
                'message' => 'Access denied.',
            ], 403)];
        }

        if ($message && (int) $message->conversation_id !== (int) $conversation->id) {
            return [null, response()->json([
                'success' => false,
                'message' => 'Message not found in this conversation.',
            ], 404)];
        }

        return [$user, null];
    }

    /**
     * @return array<int, string>
     */
    protected function messageRelations(): array
    {
        $with = ['sender:id,name,email,profile_photo_path'];
        if (ChatSchema::has('messages', 'reply_to_id')) {
            $with[] = 'replyTo.sender:id,name,email,profile_photo_path';
        }

        return $with;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function participantWrite(array $data): array
    {
        $allowed = ['joined_at', 'last_read_at', 'cleared_at', 'is_active'];
        $out = [];
        foreach ($data as $key => $value) {
            if (in_array($key, $allowed, true) || ChatSchema::has('conversation_participants', $key)) {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    /**
     * @return array<int, int>
     */
    protected function resolveMemberUserIds(string $member): array
    {
        $member = trim($member);
        if ($member === '') {
            return [];
        }

        $user = ctype_digit($member)
            ? User::query()->find((int) $member)
            : User::query()->where('uuid', $member)->first();

        if (! $user) {
            return ctype_digit($member) ? [(int) $member] : [];
        }

        return $this->linkedUserIds($user);
    }

    protected function pivotFlagOn(mixed $value): bool
    {
        return (int) ($value ?? 1) === 1;
    }

    protected function participantIsAdmin(Conversation $conversation, User $user): bool
    {
        if ((int) $conversation->created_by === (int) $user->id) {
            return true;
        }

        return (bool) $this->participantRecord($conversation, $user)?->is_admin;
    }

    protected function participantRecord(Conversation $conversation, User $user)
    {
        $rows = $conversation->participants()
            ->whereIn('user_id', $this->linkedUserIds($user))
            ->get();

        return $rows->first(fn ($row) => (int) $row->user_id === (int) $user->id) ?? $rows->first();
    }

    protected function actingParticipantUser(Conversation $conversation, User $user): User
    {
        $participant = $this->participantRecord($conversation, $user);
        if (! $participant || (int) $participant->user_id === (int) $user->id) {
            return $user;
        }

        return User::query()->find($participant->user_id) ?? $user;
    }

    /**
     * @return array{ok: bool, kind?: string, folder?: string}
     */
    protected function classifyAttachment(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension() ?: '');
        $guessed = strtolower((string) ($file->guessExtension() ?: ''));
        $video = ['mp4', 'mov', 'm4v', '3gp', 'webm', 'qt'];
        $image = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'heic', 'heif', 'svg', 'bmp'];
        $documents = ['pdf', 'doc', 'docx', 'txt'];
        $allowed = array_merge($video, $image, $documents);

        $matched = in_array($extension, $allowed, true)
            ? $extension
            : (in_array($guessed, $allowed, true) ? $guessed : null);

        if ($matched === null) {
            return ['ok' => false];
        }

        $mimeType = (string) $file->getMimeType();
        if (in_array($matched, $video, true) || str_starts_with($mimeType, 'video/')) {
            return ['ok' => true, 'kind' => 'video', 'folder' => 'messages/videos'];
        }

        if (in_array($matched, $image, true) || str_starts_with($mimeType, 'image/')) {
            return ['ok' => true, 'kind' => 'image', 'folder' => 'messages/images'];
        }

        return ['ok' => true, 'kind' => 'file', 'folder' => 'messages/files'];
    }

    protected function deniesConversation(Conversation $conversation, User $user, $businessId): bool
    {
        return (int) $conversation->business_id !== (int) $businessId
            || ! $this->userInConversation($conversation, $user);
    }

    protected function userInConversation(Conversation $conversation, User $user): bool
    {
        return $conversation->participants()
            ->whereIn('user_id', $this->linkedUserIds($user))
            ->where('is_active', true)
            ->exists();
    }

    protected function notifyNewMessage(Conversation $conversation, Message $message, User $sender): void
    {
        try {
            $this->messageNotifications->notify($conversation, $message, $sender);
        } catch (\Throwable $e) {
            Log::warning('Failed to send message push notification', [
                'conversation_id' => $conversation->id,
                'message_id' => $message->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function markMessagesAsRead(Conversation $conversation, User $user): void
    {
        $linkedIds = $this->linkedUserIds($user);

        DB::transaction(function () use ($conversation, $linkedIds) {
            $conversation->messages()
                ->whereNotIn('sender_id', $linkedIds)
                ->where('is_read', false)
                ->update([
                    'is_read' => true,
                    'read_at' => now(),
                ]);

            $conversation->participants()
                ->whereIn('user_id', $linkedIds)
                ->update(['last_read_at' => now()]);
        });
    }

    /**
     * Get User record for conversation operations.
     * If authenticated user is ParentGuardian, find or create corresponding User record.
     */
    protected function getUserForConversation($authenticatedUser, int $businessId): ?User
    {
        // If already a User, return it
        if ($authenticatedUser instanceof User) {
            return $authenticatedUser;
        }

        // If ParentGuardian, find or create corresponding User
        if ($authenticatedUser instanceof ParentGuardian) {
            $parentEmail = strtolower(trim($authenticatedUser->email));
            
            // First try to find by email and business_id (case-insensitive)
            $user = User::whereRaw('LOWER(TRIM(email)) = ?', [$parentEmail])
                ->where('business_id', $businessId)
                ->first();

            // If not found, try to find by email only (in case business_id doesn't match)
            if (!$user) {
                $user = User::whereRaw('LOWER(TRIM(email)) = ?', [$parentEmail])->first();
            }

            if (!$user) {
                try {
                    // Create a user account for the parent
                    $user = User::create([
                        'name' => $authenticatedUser->full_name,
                        'email' => $authenticatedUser->email,
                        'business_id' => $businessId,
                        'status' => 'active',
                        'branch_id' => null, // Parents don't belong to a branch
                        'password' => '', // Empty password - parent uses ParentGuardian login
                    ]);
                } catch (\Illuminate\Database\QueryException $e) {
                    // Handle unique constraint violation (email already exists)
                    if ($e->getCode() == 23000) {
                        // Email already exists, try to find it again (case-insensitive)
                        $user = User::whereRaw('LOWER(TRIM(email)) = ?', [$parentEmail])->first();
                        if (!$user) {
                            Log::error('Failed to find user after duplicate email error', [
                                'parent_email' => $authenticatedUser->email,
                                'business_id' => $businessId,
                            ]);
                            return null;
                        }
                    } else {
                        Log::error('Error creating user for parent in conversation: ' . $e->getMessage(), [
                            'parent_email' => $authenticatedUser->email,
                            'business_id' => $businessId,
                            'trace' => $e->getTraceAsString(),
                        ]);
                        throw $e;
                    }
                } catch (\Exception $e) {
                    Log::error('Error creating user for parent in conversation: ' . $e->getMessage(), [
                        'parent_email' => $authenticatedUser->email,
                        'business_id' => $businessId,
                        'trace' => $e->getTraceAsString(),
                    ]);
                    return null;
                }
            }

            return $user;
        }

        return null;
    }
}
