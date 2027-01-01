<?php
namespace App\Core;

use App\Models\BlogPost;
use App\Models\Subscriber;

require_once __DIR__ . '/Email.php';
require_once dirname(__DIR__) . '/models/BaseModel.php';
require_once dirname(__DIR__) . '/models/BlogPost.php';
require_once dirname(__DIR__) . '/models/Subscriber.php';

/** Emails verified subscribers about a published post, once. Used by the admin and by Claude. */
final class PostNotifier {
    /** @return array{sent:int,failed:int}|null null when the post was already notified, is missing, or sending failed */
    public static function notify(int $postId): ?array {
        try {
            $posts = new BlogPost();
            if ($posts->isNotified($postId)) return null;

            $post = $posts->getPostById($postId);
            if (!$post) {
                error_log("[Notification] Post $postId not found, skipping notification");
                return null;
            }

            $subscribers = (new Subscriber())->getAllVerified();
            if (empty($subscribers)) {
                error_log("[Notification] No verified subscribers to notify for post $postId");
                $posts->markAsNotified($postId);
                return ['sent' => 0, 'failed' => 0];
            }

            $email = new Email();
            $postData = ['title' => $post->title, 'excerpt' => $post->excerpt ?? '', 'slug' => $post->slug, 'featured_image' => $post->featured_image ?? null];
            $sent = $failed = 0;
            foreach ($subscribers as $subscriber) {
                $address = $subscriber['email'] ?? ($subscriber->email ?? null);
                $token = $subscriber['verification_token'] ?? ($subscriber->verification_token ?? '');
                if (!$address) continue;
                $email->sendNewPostNotification($address, $token, $postData) ? $sent++ : $failed++;
            }
            $posts->markAsNotified($postId);

            $logDir = dirname(__DIR__, 2) . '/logs';
            if (!is_dir($logDir)) mkdir($logDir, 0755, true);
            file_put_contents($logDir . '/email-debug.log', date('Y-m-d H:i:s') . " [Notification] Post '$post->title' (ID: $postId) - Sent: $sent, Failed: $failed\n", FILE_APPEND);
            error_log("[Notification] Post $postId: sent=$sent, failed=$failed");
            return ['sent' => $sent, 'failed' => $failed];
        } catch (\Exception $e) {
            error_log("[Notification] Error notifying subscribers for post $postId: " . $e->getMessage());
            return null;
        }
    }
}
