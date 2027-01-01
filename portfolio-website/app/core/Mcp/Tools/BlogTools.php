<?php
namespace App\Core\Mcp\Tools;

use App\Core\Mcp\Html;
use App\Core\Mcp\Tool;
use App\Core\Mcp\ToolError;
use App\Models\BlogPost;
use App\Models\Category;
use App\Models\OAuth;
use App\Models\Project;
use App\Models\Tag;
use App\Models\Worklog;

require_once dirname(__DIR__, 3) . '/models/BaseModel.php';
require_once dirname(__DIR__, 3) . '/models/BlogPost.php';
require_once dirname(__DIR__, 3) . '/models/Category.php';
require_once dirname(__DIR__, 3) . '/models/Tag.php';
require_once dirname(__DIR__, 3) . '/models/Project.php';
require_once dirname(__DIR__, 3) . '/models/Worklog.php';
require_once dirname(__DIR__, 2) . '/PostNotifier.php';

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
            new Tool('list_categories_tags', 'List categories and tags', 'Lists blog categories, project categories and blog tags, for save_post_draft and save_project.', [], [],
                fn() => ['blog_categories' => self::pairs((new Category())->getAllCategories()), 'project_categories' => self::pairs((new Project())->getCategories()),
                    'tags' => array_values(array_map(fn($tag) => $tag['name'], (new Tag())->getAllTags() ?: []))]),
            new Tool('save_post_draft', 'Save a blog post draft',
                'Creates a draft blog post, or changes a draft given its id; published posts cannot be changed here. Nothing is published and no one is emailed (use publish_post). '
                . 'A new post needs title, content and category_id (from list_categories_tags). When editing, fields you leave out stay as they are. '
                . 'Content is HTML (p, h2, h3, ul, ol, li, a, strong, em, blockquote, pre, code, img); scripts, frames, forms and event attributes are removed. Content that does not start with a tag is kept as Markdown, which the blog renders safely. '
                . 'Returns the post with a link to review it in the admin.',
                ['id' => ['description' => 'A draft to change. Leave out to create a new post.'] + Tool::RECORD,
                    'title' => ['type' => 'string', 'maxLength' => 200], 'content' => ['type' => 'string', 'maxLength' => 200000, 'description' => 'HTML, or Markdown.'],
                    'excerpt' => ['type' => 'string', 'maxLength' => 1000, 'description' => 'Short summary for lists.'],
                    'category_id' => ['description' => 'From list_categories_tags.'] + Tool::RECORD,
                    'tags' => ['type' => 'string', 'maxLength' => 500, 'description' => 'Comma-separated tag names; new ones are created. Replaces the post\'s tags; an empty string removes them.']],
                [], $this->saveDraft(...), ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false]),
            new Tool('publish_post', 'Publish a blog post',
                'Publishes a draft post on the public blog. This is public straight away. notify_subscribers must be given every time: true emails every verified subscriber now; '
                . 'false publishes quietly and means subscribers are never emailed about this post, even after later edits in the admin. Emails cannot be unsent. '
                . 'Posts that are already published are refused.',
                ['id' => ['description' => 'A draft from list_posts.'] + Tool::RECORD,
                    'notify_subscribers' => ['type' => 'boolean', 'description' => 'Email verified subscribers about this post. Ask the owner if they have not said.']],
                ['id', 'notify_subscribers'], $this->publish(...), ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false]),
        ];
    }

    private function publish(array $arguments): array {
        $posts = new BlogPost();
        $id = $arguments['id'];
        $post = $posts->getPostById($id);
        if (!$post) throw new ToolError('No post has this ID. Use list_posts to find it.');
        if ($post->status !== 'draft') throw new ToolError('This post is already published.');
        if (trim((string) $post->title) === '' || trim(strip_tags((string) $post->content, '<img>')) === '' || !$post->category_id) {
            throw new ToolError('This draft needs a title, content and category before it can be published.');
        }
        if (!$posts->updateStatus($id, 'published')) throw new \RuntimeException('Post could not be published.');
        // Marks the choice, so a later admin save does not email anyone.
        if (!$arguments['notify_subscribers'] && !$posts->markAsNotified($id)) throw new \RuntimeException('Post was published, but the choice not to email subscribers could not be saved. Tell the owner before they edit it in the admin.');
        $result = ['emailed' => false];
        if ($arguments['notify_subscribers']) {
            $counts = \App\Core\PostNotifier::notify($id);
            $result = $counts === null ? ['emailed' => false, 'note' => 'Subscribers were not emailed: sending failed or was already done. Check logs/email-debug.log.'] : ['emailed' => true] + $counts;
        }
        return ['post' => self::shape((array) $posts->getPostById($id)), 'subscribers' => $result];
    }

    /** @return array<int,array{id:int,name:string}> */
    private static function pairs($rows): array {
        return array_values(array_map(fn($row) => ['id' => (int) $row['id'], 'name' => $row['name']], $rows ?: []));
    }

    /** Text fields are printed as written on some pages, so they may not contain markup. */
    public static function plain(array $fields, array $names): void {
        foreach ($names as $name) {
            if (isset($fields[$name]) && preg_match('/[<>]/', $fields[$name])) throw new ToolError("$name cannot contain < or >.");
        }
    }

    /** Cleans HTML and refuses content that is empty once unsafe parts are gone. */
    public static function content(string $html, bool $markdown = false): string {
        $clean = Html::clean($html, $markdown);
        if (trim(strip_tags($clean, '<img>')) === '') throw new ToolError('content is empty once scripts and other unsafe parts are removed.');
        return $clean;
    }

    private function saveDraft(array $arguments): array {
        $posts = new BlogPost();
        $fields = array_filter(['title' => $arguments['title'], 'content' => $arguments['content'], 'excerpt' => $arguments['excerpt'], 'category_id' => $arguments['category_id']], fn($v) => $v !== null);
        if (isset($fields['title'])) {
            $fields['title'] = trim($fields['title']);
            if ($fields['title'] === '') throw new ToolError('title cannot be empty.');
        }
        self::plain($fields + ['tags' => $arguments['tags']], ['title', 'excerpt', 'tags']);
        if (isset($fields['content'])) $fields['content'] = self::content($fields['content'], true);
        if (isset($fields['excerpt'])) $fields['excerpt'] = trim($fields['excerpt']);
        if (isset($fields['category_id']) && !(new Category())->getCategoryById($fields['category_id'])) throw new ToolError('No blog category has this ID. Use list_categories_tags.');

        if ($arguments['id'] === null) {
            foreach (['title', 'content', 'category_id'] as $name) if (!isset($fields[$name])) throw new ToolError("A new post needs $name.");
            $id = $posts->createPost($fields + ['author_id' => Worklog::ownerId(), 'status' => 'draft', 'is_featured' => 0, 'featured_image' => null, 'published_at' => null]);
            if (!$id) throw new \RuntimeException('Post could not be created.');
            $id = (int) $id;
        } else {
            $id = $arguments['id'];
            $current = $posts->getPostById($id);
            if (!$current) throw new ToolError('No post has this ID. Use list_posts to find it.');
            if ($current->status !== 'draft') throw new ToolError('This post is published. Published posts can only be changed in the admin.');
            if (!$fields && $arguments['tags'] === null) throw new ToolError('Give at least one field to change.');
            $title = $fields['title'] ?? $current->title;
            // The full row is written back, so every field starts from the saved post.
            $saved = $posts->updatePost($id, ['title' => $title, 'slug' => $title === $current->title ? $current->slug : null,
                'excerpt' => $fields['excerpt'] ?? $current->excerpt, 'content' => $fields['content'] ?? $current->content,
                'featured_image' => $current->featured_image, 'category_id' => $fields['category_id'] ?? $current->category_id,
                'status' => 'draft', 'is_featured' => $current->is_featured, 'published_at' => null]);
            if (!$saved) throw new \RuntimeException('Post could not be saved.');
        }
        if ($arguments['tags'] !== null) {
            $names = array_values(array_filter(array_map(fn($name) => mb_substr(trim($name), 0, 50), explode(',', $arguments['tags'])), 'strlen'));
            $posts->attachTags($id, (new Tag())->findOrCreateTags($names));
        }
        $post = (array) $posts->getPostById($id);
        return ['post' => self::shape($post) + ['tags' => array_column($post['tags'], 'name'),
            'edit_url' => OAuth::issuer() . '/admin/editBlogPost/' . $id, 'preview_url' => OAuth::issuer() . '/blog/preview/' . $id]];
    }

    private static function shape(array $post): array {
        return ['id' => (int) $post['id'], 'title' => $post['title'], 'status' => $post['status'], 'category' => $post['category_name'], 'excerpt' => $post['excerpt'],
            'is_featured' => (bool) $post['is_featured'], 'views' => (int) $post['views'], 'published_at' => $post['status'] === 'published' ? $post['published_at'] : null,
            'updated_at' => $post['updated_at'], 'url' => $post['status'] === 'published' ? OAuth::issuer() . '/blog/article/' . $post['slug'] : null];
    }
}
