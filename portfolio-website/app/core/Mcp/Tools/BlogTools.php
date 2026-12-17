<?php
namespace App\Core\Mcp\Tools;

use App\Core\Mcp\Tool;
use App\Core\Mcp\ToolError;
use App\Models\BlogPost;
use App\Models\OAuth;

require_once dirname(__DIR__, 3) . '/models/BaseModel.php';
require_once dirname(__DIR__, 3) . '/models/BlogPost.php';

final class BlogTools {
    /** @return Tool[] */
    public function tools(): array {
        return [
            new Tool('list_posts', 'List blog posts', 'Lists blog posts, including drafts, newest first. Use get_post for the text.',
                ['status' => ['type' => 'string', 'enum' => ['draft', 'published']], 'search' => ['type' => 'string', 'description' => 'Text to find in the title.'], 'limit' => Tool::LIMIT],
                [], function (array $arguments): array {
                    $posts = new BlogPost();
                    return ['total' => $posts->getPostCount($arguments['status'], $arguments['search']),
                        'posts' => array_map(self::shape(...), $posts->getAllPosts($arguments['status'], $arguments['search'], $arguments['limit']))];
                }),
            new Tool('get_post', 'Read a blog post', 'Returns one blog post, including drafts, with its HTML content and tags.', ['id' => Tool::RECORD], ['id'], function (array $arguments): array {
                $post = (new BlogPost())->getPostById($arguments['id']);
                if (!$post) throw new ToolError('No post has this ID. Use list_posts to find it.');
                $post = (array) $post;
                return ['post' => self::shape($post) + ['content' => $post['content'], 'tags' => array_column($post['tags'], 'name'), 'featured_image' => $post['featured_image']]];
            }),
        ];
    }

    private static function shape(array $post): array {
        return ['id' => (int) $post['id'], 'title' => $post['title'], 'status' => $post['status'], 'category' => $post['category_name'], 'excerpt' => $post['excerpt'],
            'is_featured' => (bool) $post['is_featured'], 'views' => (int) $post['views'], 'published_at' => $post['status'] === 'published' ? $post['published_at'] : null,
            'updated_at' => $post['updated_at'], 'url' => $post['status'] === 'published' ? OAuth::issuer() . '/blog/article/' . $post['slug'] : null];
    }
}
