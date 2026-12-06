<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\PostComment;
use App\Models\TimelinePost;
use App\Repositories\TimelinePostRepository;
use App\Support\Media\MediaStorage;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class TimelineService
{
    protected TimelinePostRepository $repository;

    public function __construct(TimelinePostRepository $repository)
    {
        $this->repository = $repository;
    }

    /**
     * Get all posts for the authenticated user's couple.
     */
    public function getFeed(int $perPage = 15)
    {
        $user = Auth::user();
        if (! $user->couple_id) {
            throw new Exception('User does not belong to a couple.');
        }

        return $this->repository->getCouplePosts($user->couple, $perPage);
    }

    /**
     * Find a specific post.
     */
    public function findPost(int $postId): TimelinePost
    {
        $post = $this->repository->findPostWithRelations($postId);

        if (! $post) {
            throw new Exception('Post not found.');
        }

        $this->verifyPostAccess($post);

        return $post;
    }

    /**
     * Create a new post.
     */
    public function createPost(array $data, $attachment = null): TimelinePost
    {
        $user = Auth::user();
        if (! $user->couple_id) {
            throw new Exception('User does not belong to a couple.');
        }

        DB::beginTransaction();

        try {
            $postData = [
                'post_type' => $data['post_type'],
                'content' => $data['content'] ?? null,
            ];

            // Handle file attachment
            if ($attachment) {
                $postData = array_merge($postData, $this->handleFileUpload($attachment, $data['post_type']));
            }

            $post = $this->repository->createPost($user->couple, $user, $postData);

            DB::commit();

            return $post;
        } catch (Exception $e) {
            DB::rollBack();

            // Clean up uploaded file if transaction failed
            if (isset($postData['attachment_path'])) {
                app(MediaStorage::class)->delete($postData['attachment_path'], $postData['thumb_path'] ?? null);
            }

            throw $e;
        }
    }

    /**
     * Update an existing post.
     */
    public function updatePost(int $postId, array $data, $attachment = null): TimelinePost
    {
        $post = $this->findPost($postId);
        $user = Auth::user();

        if ($post->user_id !== $user->id) {
            throw new Exception('You can only edit your own posts.');
        }

        DB::beginTransaction();

        try {
            $updateData = [
                'post_type' => $data['post_type'],
                'content' => $data['content'] ?? null,
            ];

            // Handle file attachment replacement
            if ($attachment) {
                $fileData = $this->handleFileUpload($attachment, $data['post_type']);

                // Delete old attachment
                if ($post->attachment_path) {
                    app(MediaStorage::class)->delete($post->attachment_path, $post->thumb_path);
                }

                $updateData = array_merge($updateData, $fileData);
            }

            $this->repository->updatePost($post, $updateData);

            DB::commit();

            return $post->fresh();
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Delete a post.
     */
    public function deletePost(int $postId): bool
    {
        $post = $this->findPost($postId);
        $user = Auth::user();

        if ($post->user_id !== $user->id) {
            throw new Exception('You can only delete your own posts.');
        }

        // Delete attachment if exists
        if ($post->attachment_path) {
            app(MediaStorage::class)->delete($post->attachment_path, $post->thumb_path);
        }

        return $this->repository->deletePost($post);
    }

    /**
     * Add or toggle reaction on a post.
     */
    public function toggleReaction(int $postId, string $emoji): array
    {
        $this->validateEmoji($emoji);

        $post = $this->findPost($postId);
        $user = Auth::user();

        $result = $this->repository->toggleReaction($post, $user, $emoji);
        $action = $result['action'];

        // Create notification for post author (if not the reactor and action is not removed)
        if ($post->user_id !== $user->id && $action !== 'removed') {
            $emojiMap = [
                'heart' => '❤️',
                'laugh' => '😂',
                'wow' => '😮',
                'sad' => '😢',
                'angry' => '😡',
            ];

            $emojiChar = $emojiMap[$emoji] ?? '❤️';

            Notification::create([
                'user_id' => $post->user_id,
                'couple_id' => $post->couple_id,
                'type' => 'reaction',
                'post_id' => $post->id,
                'actor_id' => $user->id,
                'message' => "{$user->name} merespons postinganmu dengan {$emojiChar}",
                'link' => route('timeline.show', $post->id),
                'is_read' => false,
            ]);
        }

        // Get updated reaction summary
        $post->load('reactions');

        return [
            'removed' => $action === 'removed',
            'action' => $action,
            'summary' => $post->reaction_summary,
        ];
    }

    /**
     * Remove reaction from a post.
     */
    public function removeReaction(int $postId): bool
    {
        $post = $this->findPost($postId);
        $user = Auth::user();

        return $this->repository->removeReaction($post, $user);
    }

    /**
     * Add a comment to a post.
     */
    public function addComment(int $postId, string $content): PostComment
    {
        if (empty(trim($content))) {
            throw new Exception('Comment content cannot be empty.');
        }

        if (strlen($content) > 1000) {
            throw new Exception('Comment is too long. Maximum 1000 characters.');
        }

        $post = $this->findPost($postId);
        $user = Auth::user();

        $comment = $this->repository->addComment($post, $user, $this->sanitizeContent($content));

        // Create notification for post author (if not the commenter)
        if ($post->user_id !== $user->id) {
            $truncatedContent = strlen($content) > 50 ? substr($content, 0, 50).'...' : $content;

            Notification::create([
                'user_id' => $post->user_id,
                'couple_id' => $post->couple_id,
                'type' => 'comment',
                'post_id' => $post->id,
                'actor_id' => $user->id,
                'message' => "{$user->name} berkomentar: \"{$truncatedContent}\"",
                'link' => route('timeline.show', $post->id),
                'is_read' => false,
            ]);
        }

        return $comment;
    }

    /**
     * Get comments for a post.
     */
    public function getComments(int $postId, int $perPage = 20)
    {
        $post = $this->findPost($postId);

        return $this->repository->getPostComments($post, $perPage);
    }

    /**
     * Delete a comment.
     */
    public function deleteComment(int $commentId): bool
    {
        $comment = PostComment::with('post')->find($commentId);

        if (! $comment) {
            throw new Exception('Comment not found.');
        }

        $user = Auth::user();

        if ($comment->user_id !== $user->id) {
            throw new Exception('You can only delete your own comments.');
        }

        return $this->repository->deleteComment($comment);
    }

    /**
     * Handle file upload for post attachments.
     */
    protected function handleFileUpload($file, string $postType): array
    {
        $maxSize = $postType === 'voice_note' ? 5 * 1024 * 1024 : 10 * 1024 * 1024; // 5MB audio, 10MB images

        if ($file->getSize() > $maxSize) {
            throw new Exception('File size exceeds maximum allowed.');
        }

        $allowedMimes = $postType === 'voice_note'
            ? ['audio/mpeg', 'audio/mp3', 'audio/wav', 'audio/m4a', 'audio/aac']
            : ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];

        if (! in_array($file->getMimeType(), $allowedMimes)) {
            throw new Exception('Invalid file type.');
        }

        $media = app(MediaStorage::class);
        $stored = $postType === 'voice_note'
            ? $media->storeFile($file, 'moments')
            : $media->storeImage($file, 'moments');

        return [
            'attachment_path' => $stored->path,
            'thumb_path' => $stored->thumbPath,
            'width' => $stored->width,
            'height' => $stored->height,
            'attachment_mime_type' => $stored->mimeType,
            'attachment_size_bytes' => $stored->sizeBytes,
        ];
    }

    /**
     * Validate emoji type.
     */
    protected function validateEmoji(string $emoji): void
    {
        $validEmojis = ['heart', 'laugh', 'wow', 'sad', 'angry'];

        if (! in_array($emoji, $validEmojis)) {
            throw new Exception('Invalid emoji type.');
        }
    }

    /**
     * Sanitize content to prevent XSS.
     */
    protected function sanitizeContent(string $content): string
    {
        return e(strip_tags($content));
    }

    /**
     * Verify user has access to the post.
     */
    protected function verifyPostAccess(TimelinePost $post): void
    {
        $user = Auth::user();

        if (! $user->couple_id || $post->couple_id !== $user->couple_id) {
            throw new Exception('You do not have access to this post.');
        }
    }
}
