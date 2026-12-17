<?php

namespace App\Controllers;

use App\Core\Session;

// Explicitly require AuthController since it's not auto-loaded
require_once dirname(__DIR__) . '/controllers/AuthController.php';
require_once dirname(__DIR__) . '/config/config.php';

use App\Controllers\AuthController;

class AdminController extends BaseController {

    public function todo() {
        require_once __DIR__ . '/TodoController.php';
        (new TodoController())->index();
    }

    public function __construct() {
        // Require authentication for all admin pages
        AuthController::requireAuth();
    }

    /**
     * Apps connected through the MCP server (owner only)
     */
    public function connectedApps() {
        $oauth = $this->ownerOAuth();
        $this->view('admin/connected_apps', ['title' => 'Connected Apps', 'csrf_token' => Session::generateCsrfToken(), 'enabled' => \App\Models\OAuth::enabled(),
            'connections' => $oauth->connections((int) Session::getUserId()), 'success' => Session::getFlash('success'), 'error' => Session::getFlash('error')]);
    }

    public function revokeConnectedApp($id = 0) {
        $oauth = $this->ownerOAuth();
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && Session::verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            $oauth->revokeConnection((int) $id, (int) Session::getUserId());
            Session::setFlash('success', 'App disconnected.');
        } else {
            Session::setFlash('error', 'Could not disconnect the app. Please try again.');
        }
        header('Location: ' . BASE_URL . '/admin/connectedApps');
        exit;
    }

    private function ownerOAuth(): \App\Models\OAuth {
        require_once dirname(__DIR__) . '/models/OAuth.php';
        if (!\App\Models\Worklog::allowed()) {
            http_response_code(403);
            exit('Only the workLOG owner can manage connected apps.');
        }
        return new \App\Models\OAuth();
    }

    /**
     * Override view method to automatically include baseUrl and stats
     */
    protected function view(string $view, array $data = []) {
        $data['baseUrl'] = $this->getBaseUrl();

        // Add sidebar badge stats if not already present
        if (!isset($data['stats'])) {
            $contactModel = $this->model('Contact');
            $subscriberModel = $this->model('Subscriber');
            $data['stats'] = [
                'unread_contacts' => $contactModel->getUnreadCount(),
                'pending_subscribers' => $subscriberModel->getCount('pending')
            ];
        }

        parent::view($view, $data);
    }

    /**
     * Get the base URL from APP_BASE_URL (see app/config/config.php)
     */
    private function getBaseUrl() {
        return BASE_URL;
    }

    /**
     * Admin dashboard home
     */
    public function index() {
        // Gather statistics
        $blogPostModel = $this->model('BlogPost');
        $projectModel = $this->model('Project');
        $resourceModel = $this->model('Resource');
        $contactModel = $this->model('Contact');
        $userModel = $this->model('User');

        // Get counts
        $stats = [
            'total_posts' => $blogPostModel->getPostCount(),
            'draft_posts' => $blogPostModel->getPostCount('draft'),
            'published_posts' => $blogPostModel->getPostCount('published'),
            'total_projects' => $projectModel->getProjectCount(),
            'draft_projects' => $projectModel->getProjectCount('draft'),
            'published_projects' => $projectModel->getProjectCount('published'),
            'total_resources' => $resourceModel->getResourceCount(),
            'draft_resources' => $resourceModel->getResourceCount('draft'),
            'published_resources' => $resourceModel->getResourceCount('published'),
            'total_contacts' => count($contactModel->getAllSubmissions()),
            'unread_contacts' => $contactModel->getUnreadCount(),
            'total_users' => count($userModel->getAllAdmins())
        ];

        // Get recent content
        $recentPosts = $blogPostModel->getAllPosts(null, null, 5, 0);
        $recentProjects = $projectModel->getAllProjects(null, null, null, 5, 0);
        $recentContacts = array_slice($contactModel->getAllSubmissions(), 0, 5);

        $data = [
            'title' => 'Admin Dashboard - Vuyani Magibisela',
            'username' => Session::get('username'),
            'email' => Session::get('email'),
            'role' => Session::get('user_role'),
            'success' => Session::getFlash('success'),
            'stats' => $stats,
            'recentPosts' => $recentPosts,
            'recentProjects' => $recentProjects,
            'recentContacts' => $recentContacts
        ];

        $this->view('admin/dashboard', $data);
    }

    /**
     * Manage users (admin only)
     */
    public function users() {
        // Only admins can access user management
        AuthController::requireAdmin();

        $userModel = $this->model('User');
        $users = $userModel->getAllAdmins();

        $data = [
            'title' => 'Manage Users - Admin Dashboard',
            'users' => $users,
            'success' => Session::getFlash('success'),
            'error' => Session::getFlash('error')
        ];

        $this->view('admin/users', $data);
    }

    /**
     * Create new user (AJAX)
     */
    public function createUser() {
        header('Content-Type: application/json');

        AuthController::requireAdmin();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['success' => false, 'error' => 'Invalid request method']);
            exit;
        }

        $data = json_decode(file_get_contents('php://input'), true);

        // Validate
        if (empty($data['username']) || empty($data['email']) || empty($data['password'])) {
            echo json_encode(['success' => false, 'error' => 'All fields are required']);
            exit;
        }

        if (strlen($data['password']) < 8) {
            echo json_encode(['success' => false, 'error' => 'Password must be at least 8 characters']);
            exit;
        }

        $userModel = $this->model('User');

        // Check if username or email already exists
        if ($userModel->findByUsername($data['username'])) {
            echo json_encode(['success' => false, 'error' => 'Username already exists']);
            exit;
        }

        if ($userModel->findByEmail($data['email'])) {
            echo json_encode(['success' => false, 'error' => 'Email already exists']);
            exit;
        }

        // Create user
        $userId = $userModel->createBasicUser([
            'username' => $data['username'],
            'email' => $data['email'],
            'password' => $data['password'],
            'role' => $data['role'] ?? 'user'
        ]);

        if ($userId) {
            echo json_encode(['success' => true, 'userId' => $userId]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Failed to create user']);
        }
        exit;
    }

    /**
     * Update user (AJAX)
     */
    public function updateUser($id) {
        header('Content-Type: application/json');

        try {
            AuthController::requireAdmin();

            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                echo json_encode(['success' => false, 'error' => 'Invalid request method']);
                exit;
            }

            $data = json_decode(file_get_contents('php://input'), true);
            error_log("UpdateUser - ID: $id, Data: " . json_encode($data));

            // Validate
            if (empty($data['username']) || empty($data['email'])) {
                echo json_encode(['success' => false, 'error' => 'Username and email are required']);
                exit;
            }

            $userModel = $this->model('User');

            // Check if username exists for different user
            $existingUser = $userModel->findByUsername($data['username']);
            error_log("UpdateUser - Existing user by username: " . json_encode($existingUser));
            if ($existingUser && $existingUser->id != $id) {
                echo json_encode(['success' => false, 'error' => 'Username already exists']);
                exit;
            }

            // Check if email exists for different user
            $existingUser = $userModel->findByEmail($data['email']);
            error_log("UpdateUser - Existing user by email: " . json_encode($existingUser));
            if ($existingUser && $existingUser->id != $id) {
                echo json_encode(['success' => false, 'error' => 'Email already exists']);
                exit;
            }

            // Update user
            $success = $userModel->updateUser($id, [
                'username' => $data['username'],
                'email' => $data['email'],
                'role' => $data['role'] ?? 'user'
            ]);
            error_log("UpdateUser - Success result: " . ($success ? 'true' : 'false'));

            if ($success) {
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['success' => false, 'error' => 'Failed to update user']);
            }
        } catch (Exception $e) {
            error_log("UpdateUser - Exception: " . $e->getMessage());
            echo json_encode(['success' => false, 'error' => 'Server error: ' . $e->getMessage()]);
        }
        exit;
    }

    /**
     * Reset user password (AJAX)
     */
    public function resetUserPassword($id) {
        header('Content-Type: application/json');

        try {
            AuthController::requireAdmin();

            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                echo json_encode(['success' => false, 'error' => 'Invalid request method']);
                exit;
            }

            $data = json_decode(file_get_contents('php://input'), true);
            error_log("ResetPassword - ID: $id");

            if (empty($data['password'])) {
                echo json_encode(['success' => false, 'error' => 'Password is required']);
                exit;
            }

            if (strlen($data['password']) < 8) {
                echo json_encode(['success' => false, 'error' => 'Password must be at least 8 characters']);
                exit;
            }

            $userModel = $this->model('User');

            // Update password
            $success = $userModel->updatePassword($id, $data['password']);
            error_log("ResetPassword - Success result: " . ($success ? 'true' : 'false'));

            if ($success) {
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['success' => false, 'error' => 'Failed to reset password']);
            }
        } catch (Exception $e) {
            error_log("ResetPassword - Exception: " . $e->getMessage());
            echo json_encode(['success' => false, 'error' => 'Server error: ' . $e->getMessage()]);
        }
        exit;
    }

    /**
     * Delete user (AJAX)
     */
    public function deleteUser($id) {
        header('Content-Type: application/json');

        AuthController::requireAdmin();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['success' => false, 'error' => 'Invalid request method']);
            exit;
        }

        // Prevent deleting yourself
        if ($id == Session::getUserId()) {
            echo json_encode(['success' => false, 'error' => 'You cannot delete your own account']);
            exit;
        }

        $userModel = $this->model('User');

        $success = $userModel->deleteUser($id);

        if ($success) {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Failed to delete user']);
        }
        exit;
    }

    /**
     * Manage blog posts - List all posts
     */
    public function blog() {
        $blogPostModel = $this->model('BlogPost');

        // Get filter and search parameters
        $status = $_GET['status'] ?? null;
        $search = $_GET['search'] ?? null;
        $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
        $perPage = 20;
        $offset = ($page - 1) * $perPage;

        // Get posts and total count
        $posts = $blogPostModel->getAllPosts($status, $search, $perPage, $offset);
        $totalPosts = $blogPostModel->getPostCount($status, $search);
        $totalPages = ceil($totalPosts / $perPage);

        $data = [
            'title' => 'Manage Blog - Admin Dashboard',
            'posts' => $posts,
            'currentPage' => $page,
            'totalPages' => $totalPages,
            'totalPosts' => $totalPosts,
            'status' => $status,
            'search' => $search,
            'success' => Session::getFlash('success'),
            'error' => Session::getFlash('error')
        ];

        $this->view('admin/blog', $data);
    }

    /**
     * Create new blog post - Show form
     */
    public function createBlogPost() {
        $categoryModel = $this->model('Category');
        $categories = $categoryModel->getAllCategories();

        $data = [
            'title' => 'Create New Post - Blog Admin',
            'categories' => $categories,
            'csrf_token' => Session::generateCsrfToken(),
            'error' => Session::getFlash('error')
        ];

        $this->view('admin/blog_form', $data);
    }

    /**
     * Store new blog post - Handle form submission
     */
    public function storeBlogPost() {
        $baseUrl = $this->getBaseUrl();

        // Only accept POST requests
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . $baseUrl . '/admin/blog');
            exit;
        }

        // Verify CSRF token
        if (!Session::verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            Session::setFlash('error', 'Invalid request. Please try again.');
            header('Location: ' . $baseUrl . '/admin/createBlogPost');
            exit;
        }

        // Validate input
        $errors = $this->validateBlogPost($_POST);

        if (!empty($errors)) {
            Session::setFlash('error', implode('<br>', $errors));
            header('Location: ' . $baseUrl . '/admin/createBlogPost');
            exit;
        }

        $blogPostModel = $this->model('BlogPost');
        $tagModel = $this->model('Tag');

        // Prepare post data
        $postData = [
            'title' => trim($_POST['title']),
            'slug' => !empty($_POST['slug']) ? trim($_POST['slug']) : null,
            'excerpt' => trim($_POST['excerpt'] ?? ''),
            'content' => $_POST['content'],
            'featured_image' => $_POST['featured_image'] ?? null,
            'category_id' => (int)$_POST['category_id'],
            'author_id' => Session::getUserId(),
            'status' => $_POST['status'] ?? 'draft',
            'is_featured' => isset($_POST['is_featured']) ? 1 : 0,
            'published_at' => $_POST['published_at'] ?? null
        ];

        // Create post
        $postId = $blogPostModel->createPost($postData);

        if ($postId) {
            // Handle tags
            if (!empty($_POST['tags'])) {
                $tagNames = array_map('trim', explode(',', $_POST['tags']));
                $tagIds = $tagModel->findOrCreateTags($tagNames);
                $blogPostModel->attachTags($postId, $tagIds);
            }

            // Notify subscribers if published
            if (($postData['status'] ?? '') === 'published') {
                $this->notifySubscribersOfNewPost($postId);
            }

            Session::setFlash('success', 'Blog post created successfully!');
            header('Location: ' . $baseUrl . '/admin/blog');
        } else {
            Session::setFlash('error', 'Failed to create blog post. Please try again.');
            header('Location: ' . $baseUrl . '/admin/createBlogPost');
        }
        exit;
    }

    /**
     * Edit blog post - Show form
     */
    public function editBlogPost($id) {
        $baseUrl = $this->getBaseUrl();
        $blogPostModel = $this->model('BlogPost');
        $categoryModel = $this->model('Category');

        $post = $blogPostModel->getPostById($id);

        if (!$post) {
            Session::setFlash('error', 'Blog post not found.');
            header('Location: ' . $baseUrl . '/admin/blog');
            exit;
        }

        $categories = $categoryModel->getAllCategories();

        // Get tags as comma-separated string
        $tagNames = array_map(function($tag) {
            return $tag['name'];
        }, $post->tags);
        $tagsString = implode(', ', $tagNames);

        $data = [
            'title' => 'Edit Post - Blog Admin',
            'post' => $post,
            'categories' => $categories,
            'tagsString' => $tagsString,
            'csrf_token' => Session::generateCsrfToken(),
            'error' => Session::getFlash('error')
        ];

        $this->view('admin/blog_form', $data);
    }

    /**
     * Update blog post - Handle form submission
     */
    public function updateBlogPost($id) {
        $baseUrl = $this->getBaseUrl();

        // Only accept POST requests
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . $baseUrl . '/admin/blog');
            exit;
        }

        // Verify CSRF token
        if (!Session::verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            Session::setFlash('error', 'Invalid request. Please try again.');
            header('Location: ' . $baseUrl . "/admin/editBlogPost/$id");
            exit;
        }

        // Validate input
        $errors = $this->validateBlogPost($_POST, $id);

        if (!empty($errors)) {
            Session::setFlash('error', implode('<br>', $errors));
            header('Location: ' . $baseUrl . "/admin/editBlogPost/$id");
            exit;
        }

        $blogPostModel = $this->model('BlogPost');
        $tagModel = $this->model('Tag');

        // Prepare post data
        $postData = [
            'title' => trim($_POST['title']),
            'slug' => !empty($_POST['slug']) ? trim($_POST['slug']) : null,
            'excerpt' => trim($_POST['excerpt'] ?? ''),
            'content' => $_POST['content'],
            'featured_image' => $_POST['featured_image'] ?? null,
            'category_id' => (int)$_POST['category_id'],
            'status' => $_POST['status'] ?? 'draft',
            'is_featured' => isset($_POST['is_featured']) ? 1 : 0,
            'published_at' => $_POST['published_at'] ?? null
        ];

        // Update post
        $success = $blogPostModel->updatePost($id, $postData);

        if ($success) {
            // Handle tags
            if (isset($_POST['tags'])) {
                $tagNames = !empty($_POST['tags']) ? array_map('trim', explode(',', $_POST['tags'])) : [];
                $tagIds = $tagModel->findOrCreateTags($tagNames);
                $blogPostModel->attachTags($id, $tagIds);
            }

            // Notify subscribers if published (isNotified check inside prevents duplicates)
            if (($postData['status'] ?? '') === 'published') {
                $this->notifySubscribersOfNewPost($id);
            }

            Session::setFlash('success', 'Blog post updated successfully!');
            header('Location: ' . $baseUrl . '/admin/blog');
        } else {
            Session::setFlash('error', 'Failed to update blog post. Please try again.');
            header('Location: ' . $baseUrl . "/admin/editBlogPost/$id");
        }
        exit;
    }

    /**
     * Delete blog post
     */
    public function deleteBlogPost($id) {
        $baseUrl = $this->getBaseUrl();
        $blogPostModel = $this->model('BlogPost');

        $success = $blogPostModel->deletePost($id);

        if ($success) {
            Session::setFlash('success', 'Blog post deleted successfully.');
        } else {
            Session::setFlash('error', 'Failed to delete blog post.');
        }

        header('Location: ' . $baseUrl . '/admin/blog');
        exit;
    }

    /**
     * Toggle featured status (AJAX)
     */
    public function toggleFeatured($id) {
        header('Content-Type: application/json');

        $type = $_GET['type'] ?? 'post'; // 'post' or 'project'

        if ($type === 'project') {
            $projectModel = $this->model('Project');
            $success = $projectModel->toggleFeatured($id);
        } else {
            $blogPostModel = $this->model('BlogPost');
            $success = $blogPostModel->toggleFeatured($id);
        }

        echo json_encode(['success' => $success]);
        exit;
    }

    /**
     * Upload image (AJAX)
     */
    public function uploadImage() {
        header('Content-Type: application/json');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['success' => false, 'error' => 'Invalid request method']);
            exit;
        }

        if (!isset($_FILES['image'])) {
            echo json_encode(['success' => false, 'error' => 'No image provided']);
            exit;
        }

        $file = $_FILES['image'];

        // Validate file
        $allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp', 'image/gif'];
        $maxSize = 5 * 1024 * 1024; // 5MB

        if (!in_array($file['type'], $allowedTypes)) {
            echo json_encode(['success' => false, 'error' => 'Invalid file type. Only JPG, PNG, WEBP, and GIF allowed.']);
            exit;
        }

        if ($file['size'] > $maxSize) {
            echo json_encode(['success' => false, 'error' => 'File too large. Maximum size is 5MB.']);
            exit;
        }

        // Generate unique filename
        $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
        $filename = uniqid('blog_') . '_' . time() . '.' . $extension;

        // Upload path
        $uploadDir = dirname(__DIR__, 2) . '/public/images/blog/uploads/';
        $uploadPath = $uploadDir . $filename;

        // Move uploaded file
        if (move_uploaded_file($file['tmp_name'], $uploadPath)) {
            // Return relative URL with baseUrl prefix
            $baseUrl = $this->getBaseUrl();
            $imageUrl = $baseUrl . '/images/blog/uploads/' . $filename;

            echo json_encode([
                'success' => true,
                'url' => $imageUrl,
                'filename' => $filename
            ]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Failed to upload image']);
        }

        exit;
    }

    /**
     * Admin profile page (edit own name, email, bio, avatar, password)
     */
    public function profile() {
        $userModel = $this->model('User');
        $userId = Session::get('user_id');
        $user = $userModel->findById($userId);

        if (!$user) {
            header('Location: ' . $this->getBaseUrl() . '/auth/login');
            exit;
        }

        $errors = [];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $update = [
                'first_name'    => trim($_POST['first_name'] ?? ''),
                'last_name'     => trim($_POST['last_name'] ?? ''),
                'email'         => trim($_POST['email'] ?? ''),
                'bio'           => trim($_POST['bio'] ?? ''),
            ];

            if (!empty($_POST['profile_image'])) {
                $update['profile_image'] = trim($_POST['profile_image']);
            }

            if (!filter_var($update['email'], FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Please provide a valid email address.';
            }

            // Optional password change
            $newPassword = $_POST['new_password'] ?? '';
            $confirmPassword = $_POST['confirm_password'] ?? '';
            if (!empty($newPassword) || !empty($confirmPassword)) {
                if ($newPassword !== $confirmPassword) {
                    $errors[] = 'New password and confirmation do not match.';
                } elseif (strlen($newPassword) < 8) {
                    $errors[] = 'Password must be at least 8 characters.';
                }
            }

            if (empty($errors)) {
                $ok = $userModel->updateProfile($userId, $update);

                if ($ok && !empty($newPassword)) {
                    $userModel->updatePassword($userId, $newPassword);
                }

                if ($ok) {
                    // Refresh session email if changed
                    Session::set('email', $update['email']);
                    Session::setFlash('success', 'Profile updated successfully.');
                    header('Location: ' . $this->getBaseUrl() . '/admin/profile');
                    exit;
                }

                $errors[] = 'Failed to update profile. Please try again.';
            }

            // Reload user with submitted values for redisplay
            $user = array_merge((array)$user, $update);
        }

        $this->view('admin/profile', [
            'title'  => 'My Profile - Admin Dashboard',
            'user'   => $user,
            'errors' => $errors,
            'success' => Session::getFlash('success'),
        ]);
    }

    /**
     * Upload profile/avatar image (AJAX)
     */
    public function uploadProfileImage() {
        header('Content-Type: application/json');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['success' => false, 'error' => 'Invalid request method']);
            exit;
        }

        if (!isset($_FILES['image'])) {
            echo json_encode(['success' => false, 'error' => 'No image provided']);
            exit;
        }

        $file = $_FILES['image'];

        $allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp', 'image/gif'];
        $maxSize = 5 * 1024 * 1024; // 5MB

        if (!in_array($file['type'], $allowedTypes)) {
            echo json_encode(['success' => false, 'error' => 'Invalid file type. Only JPG, PNG, WEBP, and GIF allowed.']);
            exit;
        }

        if ($file['size'] > $maxSize) {
            echo json_encode(['success' => false, 'error' => 'File too large. Maximum size is 5MB.']);
            exit;
        }

        $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
        $userId = (int) Session::get('user_id');
        $filename = 'profile_' . $userId . '_' . time() . '.' . $extension;

        $uploadDir = dirname(__DIR__, 2) . '/public/images/profiles/';
        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0755, true);
        }
        $uploadPath = $uploadDir . $filename;

        if (move_uploaded_file($file['tmp_name'], $uploadPath)) {
            $baseUrl = $this->getBaseUrl();
            $imageUrl = $baseUrl . '/images/profiles/' . $filename;

            echo json_encode([
                'success' => true,
                'url' => $imageUrl,
                'filename' => $filename
            ]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Failed to upload image']);
        }

        exit;
    }

    /**
     * Return post stats as JSON for the admin blog modal.
     * GET /admin/postStats/{id}
     */
    public function postStats($id = '') {
        header('Content-Type: application/json');
        $id = (int)$id;
        if ($id <= 0) {
            echo json_encode(['success' => false, 'error' => 'Invalid ID']);
            exit;
        }

        $blogModel     = $this->model('BlogPost');
        $reactionModel = $this->model('Reaction');
        $commentModel  = $this->model('Comment');

        $post = $blogModel->getPostById($id);
        if (!$post) {
            echo json_encode(['success' => false, 'error' => 'Post not found']);
            exit;
        }

        $post = (array)$post;
        $baseUrl = $this->getBaseUrl();

        echo json_encode([
            'success'         => true,
            'post'            => [
                'id'             => $post['id'],
                'title'          => $post['title'],
                'slug'           => $post['slug'],
                'status'         => $post['status'],
                'is_featured'    => (bool)$post['is_featured'],
                'featured_image' => $post['featured_image'] ?? '',
                'category_name'  => $post['category_name'] ?? '',
                'views'          => (int)($post['views'] ?? 0),
                'published_at'   => $post['published_at'] ?? '',
                'created_at'     => $post['created_at'] ?? '',
            ],
            'reactions'       => $reactionModel->getCounts($id),
            'pendingComments' => $commentModel->getCount($id, 'pending'),
            'comments'        => $commentModel->getAllForAdmin($id),
            'baseUrl'         => $baseUrl,
        ]);
        exit;
    }

    /**
     * Approve a comment (AJAX POST).
     * POST /admin/approveComment/{id}
     */
    public function approveComment($id = '') {
        header('Content-Type: application/json');
        $id = (int)$id;
        if ($id <= 0) { echo json_encode(['success' => false]); exit; }

        $commentModel = $this->model('Comment');
        $ok = $commentModel->updateStatus($id, 'approved');
        echo json_encode(['success' => $ok]);
        exit;
    }

    /**
     * Delete a comment (AJAX POST).
     * POST /admin/deleteComment/{id}
     */
    public function deleteComment($id = '') {
        header('Content-Type: application/json');
        $id = (int)$id;
        if ($id <= 0) { echo json_encode(['success' => false]); exit; }

        $commentModel = $this->model('Comment');
        $ok = $commentModel->deleteComment($id);
        echo json_encode(['success' => $ok]);
        exit;
    }

    /**
     * Mark a comment as spam (AJAX POST).
     * POST /admin/spamComment/{id}
     */
    public function spamComment($id = '') {
        header('Content-Type: application/json');
        $id = (int)$id;
        if ($id <= 0) { echo json_encode(['success' => false]); exit; }

        $commentModel = $this->model('Comment');
        $ok = $commentModel->updateStatus($id, 'spam');
        echo json_encode(['success' => $ok]);
        exit;
    }

    /**
     * Notify all verified subscribers about a new blog post
     * @param int $postId
     */
    private function notifySubscribersOfNewPost($postId) {
        try {
            $blogPostModel = $this->model('BlogPost');
            $subscriberModel = $this->model('Subscriber');

            // Skip if already notified
            if ($blogPostModel->isNotified($postId)) {
                return;
            }

            $post = $blogPostModel->getPostById($postId);
            if (!$post) {
                error_log("[Notification] Post $postId not found, skipping notification");
                return;
            }

            $subscribers = $subscriberModel->getAllVerified();
            if (empty($subscribers)) {
                error_log("[Notification] No verified subscribers to notify for post $postId");
                $blogPostModel->markAsNotified($postId);
                return;
            }

            $email = new \App\Core\Email();
            $postData = [
                'title' => $post->title,
                'excerpt' => $post->excerpt ?? '',
                'slug' => $post->slug,
                'featured_image' => $post->featured_image ?? null
            ];

            $sent = 0;
            $failed = 0;

            foreach ($subscribers as $subscriber) {
                $subscriberEmail = $subscriber['email'] ?? ($subscriber->email ?? null);
                $unsubToken = $subscriber['verification_token'] ?? ($subscriber->verification_token ?? '');

                if (!$subscriberEmail) {
                    continue;
                }

                $result = $email->sendNewPostNotification($subscriberEmail, $unsubToken, $postData);
                if ($result) {
                    $sent++;
                } else {
                    $failed++;
                }
            }

            $blogPostModel->markAsNotified($postId);

            $logDir = dirname(__DIR__, 2) . '/logs';
            if (!is_dir($logDir)) {
                mkdir($logDir, 0755, true);
            }
            $logMessage = date('Y-m-d H:i:s') . " [Notification] Post '$post->title' (ID: $postId) - Sent: $sent, Failed: $failed\n";
            file_put_contents($logDir . '/email-debug.log', $logMessage, FILE_APPEND);

            error_log("[Notification] Post $postId: sent=$sent, failed=$failed");

        } catch (\Exception $e) {
            error_log("[Notification] Error notifying subscribers for post $postId: " . $e->getMessage());
        }
    }

    /**
     * Validate blog post data
     */
    private function validateBlogPost($data, $excludeId = null) {
        $errors = [];

        // Title validation
        if (empty($data['title'])) {
            $errors[] = 'Title is required';
        } elseif (strlen($data['title']) > 200) {
            $errors[] = 'Title must not exceed 200 characters';
        }

        // Content validation
        if (empty($data['content'])) {
            $errors[] = 'Content is required';
        }

        // Category validation
        if (empty($data['category_id'])) {
            $errors[] = 'Category is required';
        }

        // Slug validation (if provided)
        if (!empty($data['slug'])) {
            if (!preg_match('/^[a-z0-9-]+$/', $data['slug'])) {
                $errors[] = 'Slug must contain only lowercase letters, numbers, and hyphens';
            }

            // Check uniqueness
            $blogPostModel = $this->model('BlogPost');
            if ($excludeId) {
                // Editing - check if slug exists for different post
                $existing = $blogPostModel->getAllPosts(null, null, 1, 0);
                // This is a simplified check - in production, you'd have a dedicated method
            }
        }

        return $errors;
    }

    /**
     * Category management - List categories
     */
    public function categories() {
        $categoryModel = $this->model('Category');
        $categories = $categoryModel->getAllCategories();

        // Get post count for each category
        foreach ($categories as &$category) {
            $category['post_count'] = $categoryModel->getPostCount($category['id']);
        }

        $data = [
            'title' => 'Manage Categories - Blog Admin',
            'categories' => $categories,
            'csrf_token' => Session::generateCsrfToken(),
            'success' => Session::getFlash('success'),
            'error' => Session::getFlash('error')
        ];

        $this->view('admin/categories', $data);
    }

    /**
     * Create category
     */
    public function storeCategory() {
        $baseUrl = $this->getBaseUrl();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . $baseUrl . '/admin/categories');
            exit;
        }

        if (!Session::verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            Session::setFlash('error', 'Invalid request');
            header('Location: ' . $baseUrl . '/admin/categories');
            exit;
        }

        $categoryModel = $this->model('Category');

        $categoryData = [
            'name' => trim($_POST['name']),
            'slug' => trim($_POST['slug'] ?? ''),
            'description' => trim($_POST['description'] ?? '')
        ];

        $categoryId = $categoryModel->createCategory($categoryData);

        if ($categoryId) {
            Session::setFlash('success', 'Category created successfully!');
        } else {
            Session::setFlash('error', 'Failed to create category.');
        }

        header('Location: ' . $baseUrl . '/admin/categories');
        exit;
    }

    /**
     * Update category
     */
    public function updateCategory($id) {
        $baseUrl = $this->getBaseUrl();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . $baseUrl . '/admin/categories');
            exit;
        }

        if (!Session::verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            Session::setFlash('error', 'Invalid request');
            header('Location: ' . $baseUrl . '/admin/categories');
            exit;
        }

        $categoryModel = $this->model('Category');

        $categoryData = [
            'name' => trim($_POST['name']),
            'slug' => trim($_POST['slug'] ?? ''),
            'description' => trim($_POST['description'] ?? '')
        ];

        $success = $categoryModel->updateCategory($id, $categoryData);

        if ($success) {
            Session::setFlash('success', 'Category updated successfully!');
        } else {
            Session::setFlash('error', 'Failed to update category.');
        }

        header('Location: ' . $baseUrl . '/admin/categories');
        exit;
    }

    /**
     * Delete category
     */
    public function deleteCategory($id) {
        $baseUrl = $this->getBaseUrl();
        $categoryModel = $this->model('Category');

        $success = $categoryModel->deleteCategory($id);

        if ($success) {
            Session::setFlash('success', 'Category deleted successfully.');
        } else {
            Session::setFlash('error', 'Cannot delete category. It may have blog posts associated with it.');
        }

        header('Location: ' . $baseUrl . '/admin/categories');
        exit;
    }

    /**
     * Manage projects - List all projects
     */
    public function projects() {
        $projectModel = $this->model('Project');

        // Get filter and search parameters
        $status = $_GET['status'] ?? null;
        $categoryId = $_GET['category'] ?? null;
        $search = $_GET['search'] ?? null;
        $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
        $perPage = 20;
        $offset = ($page - 1) * $perPage;

        // Get projects and total count
        $projects = $projectModel->getAllProjects($status, $categoryId, $search, $perPage, $offset);
        $totalProjects = $projectModel->getProjectCount($status, $categoryId, $search);
        $totalPages = ceil($totalProjects / $perPage);

        // Get categories for filter
        $categories = $projectModel->getCategories();

        $data = [
            'title' => 'Manage Projects - Admin Dashboard',
            'projects' => $projects,
            'categories' => $categories,
            'currentPage' => $page,
            'totalPages' => $totalPages,
            'totalProjects' => $totalProjects,
            'status' => $status,
            'categoryId' => $categoryId,
            'search' => $search,
            'success' => Session::getFlash('success'),
            'error' => Session::getFlash('error')
        ];

        $this->view('admin/projects', $data);
    }

    /**
     * Create new project - Show form
     */
    public function createProject() {
        $projectModel = $this->model('Project');
        $categories = $projectModel->getCategories();

        $data = [
            'title' => 'Create New Project - Admin',
            'categories' => $categories,
            'csrf_token' => Session::generateCsrfToken(),
            'error' => Session::getFlash('error')
        ];

        $this->view('admin/project_form', $data);
    }

    /**
     * Store new project - Handle form submission
     */
    public function storeProject() {
        $baseUrl = $this->getBaseUrl();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . $baseUrl . '/admin/projects');
            exit;
        }

        if (!Session::verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            Session::setFlash('error', 'Invalid request. Please try again.');
            header('Location: ' . $baseUrl . '/admin/createProject');
            exit;
        }

        // Validate input
        $errors = $this->validateProject($_POST);

        if (!empty($errors)) {
            Session::setFlash('error', implode('<br>', $errors));
            header('Location: ' . $baseUrl . '/admin/createProject');
            exit;
        }

        $projectModel = $this->model('Project');

        // Prepare project data
        $projectData = [
            'title' => trim($_POST['title']),
            'slug' => !empty($_POST['slug']) ? trim($_POST['slug']) : null,
            'description' => trim($_POST['description'] ?? ''),
            'content' => $_POST['content'],
            'category_id' => (int)$_POST['category_id'],
            'featured_image' => $_POST['featured_image'] ?? null,
            'client' => trim($_POST['client'] ?? ''),
            'completion_date' => $_POST['completion_date'] ?? null,
            'technologies' => trim($_POST['technologies'] ?? ''),
            'project_url' => trim($_POST['project_url'] ?? ''),
            'github_url' => trim($_POST['github_url'] ?? ''),
            'is_featured' => isset($_POST['is_featured']) ? 1 : 0,
            'status' => $_POST['status'] ?? 'draft',
            'author_id' => Session::getUserId()
        ];

        // Create project
        $projectId = $projectModel->createProject($projectData);

        if ($projectId) {
            // Handle gallery images if provided
            if (!empty($_POST['gallery_images'])) {
                $galleryImages = json_decode($_POST['gallery_images'], true);
                if (is_array($galleryImages)) {
                    foreach ($galleryImages as $index => $imagePath) {
                        $projectModel->addProjectImage($projectId, $imagePath, null, $index + 1);
                    }
                }
            }

            Session::setFlash('success', 'Project created successfully!');
            header('Location: ' . $baseUrl . '/admin/projects');
        } else {
            Session::setFlash('error', 'Failed to create project. Please try again.');
            header('Location: ' . $baseUrl . '/admin/createProject');
        }
        exit;
    }

    /**
     * Edit project - Show form
     */
    public function editProject($id) {
        $baseUrl = $this->getBaseUrl();
        $projectModel = $this->model('Project');

        $project = $projectModel->getProjectById($id);

        if (!$project) {
            Session::setFlash('error', 'Project not found.');
            header('Location: ' . $baseUrl . '/admin/projects');
            exit;
        }

        $categories = $projectModel->getCategories();

        $data = [
            'title' => 'Edit Project - Admin',
            'project' => $project,
            'categories' => $categories,
            'csrf_token' => Session::generateCsrfToken(),
            'error' => Session::getFlash('error')
        ];

        $this->view('admin/project_form', $data);
    }

    /**
     * Update project - Handle form submission
     */
    public function updateProject($id) {
        $baseUrl = $this->getBaseUrl();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . $baseUrl . '/admin/projects');
            exit;
        }

        if (!Session::verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            Session::setFlash('error', 'Invalid request. Please try again.');
            header('Location: ' . $baseUrl . "/admin/editProject/$id");
            exit;
        }

        // Validate input
        $errors = $this->validateProject($_POST, $id);

        if (!empty($errors)) {
            Session::setFlash('error', implode('<br>', $errors));
            header('Location: ' . $baseUrl . "/admin/editProject/$id");
            exit;
        }

        $projectModel = $this->model('Project');

        // Prepare project data
        $projectData = [
            'title' => trim($_POST['title']),
            'slug' => !empty($_POST['slug']) ? trim($_POST['slug']) : null,
            'description' => trim($_POST['description'] ?? ''),
            'content' => $_POST['content'],
            'category_id' => (int)$_POST['category_id'],
            'featured_image' => $_POST['featured_image'] ?? null,
            'client' => trim($_POST['client'] ?? ''),
            'completion_date' => $_POST['completion_date'] ?? null,
            'technologies' => trim($_POST['technologies'] ?? ''),
            'project_url' => trim($_POST['project_url'] ?? ''),
            'github_url' => trim($_POST['github_url'] ?? ''),
            'is_featured' => isset($_POST['is_featured']) ? 1 : 0,
            'status' => $_POST['status'] ?? 'draft'
        ];

        // Update project
        $success = $projectModel->updateProject($id, $projectData);

        if ($success) {
            // Sync gallery images
            if (isset($_POST['gallery_images'])) {
                $galleryImages = json_decode($_POST['gallery_images'], true);
                if (is_array($galleryImages)) {
                    $projectModel->syncProjectImages($id, $galleryImages);
                }
            }

            Session::setFlash('success', 'Project updated successfully!');
            header('Location: ' . $baseUrl . '/admin/projects');
        } else {
            Session::setFlash('error', 'Failed to update project. Please try again.');
            header('Location: ' . $baseUrl . "/admin/editProject/$id");
        }
        exit;
    }

    /**
     * Delete project
     */
    public function deleteProject($id) {
        $baseUrl = $this->getBaseUrl();
        $projectModel = $this->model('Project');

        $success = $projectModel->deleteProject($id);

        if ($success) {
            Session::setFlash('success', 'Project deleted successfully.');
        } else {
            Session::setFlash('error', 'Failed to delete project.');
        }

        header('Location: ' . $baseUrl . '/admin/projects');
        exit;
    }

    /**
     * Upload project image (AJAX)
     */
    public function uploadProjectImage() {
        header('Content-Type: application/json');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['success' => false, 'error' => 'Invalid request method']);
            exit;
        }

        if (!isset($_FILES['image'])) {
            echo json_encode(['success' => false, 'error' => 'No image provided']);
            exit;
        }

        $file = $_FILES['image'];

        // Validate file
        $allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp', 'image/gif'];
        $maxSize = 5 * 1024 * 1024; // 5MB

        if (!in_array($file['type'], $allowedTypes)) {
            echo json_encode(['success' => false, 'error' => 'Invalid file type. Only JPG, PNG, WEBP, and GIF allowed.']);
            exit;
        }

        if ($file['size'] > $maxSize) {
            echo json_encode(['success' => false, 'error' => 'File too large. Maximum size is 5MB.']);
            exit;
        }

        // Determine upload directory based on type
        $type = $_POST['type'] ?? 'featured'; // 'featured' or 'gallery'

        if ($type === 'gallery') {
            $uploadDir = dirname(__DIR__, 2) . '/public/images/projects/gallery/';
            $prefix = 'gallery_';
        } else {
            $uploadDir = dirname(__DIR__, 2) . '/public/images/projects/uploads/';
            $prefix = 'project_';
        }

        // Generate unique filename
        $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
        $filename = uniqid($prefix) . '_' . time() . '.' . $extension;

        $uploadPath = $uploadDir . $filename;

        // Move uploaded file
        if (move_uploaded_file($file['tmp_name'], $uploadPath)) {
            // Return relative URL with baseUrl prefix
            $baseUrl = $this->getBaseUrl();
            $imageUrl = ($type === 'gallery')
                ? $baseUrl . '/images/projects/gallery/' . $filename
                : $baseUrl . '/images/projects/uploads/' . $filename;

            echo json_encode([
                'success' => true,
                'url' => $imageUrl,
                'filename' => $filename
            ]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Failed to upload image']);
        }

        exit;
    }

    /**
     * Validate project data
     */
    private function validateProject($data, $excludeId = null) {
        $errors = [];

        // Title validation
        if (empty($data['title'])) {
            $errors[] = 'Title is required';
        } elseif (strlen($data['title']) > 200) {
            $errors[] = 'Title must not exceed 200 characters';
        }

        // Content validation
        if (empty($data['content'])) {
            $errors[] = 'Content is required';
        }

        // Category validation
        if (empty($data['category_id'])) {
            $errors[] = 'Category is required';
        }

        // Slug validation (if provided)
        if (!empty($data['slug'])) {
            if (!preg_match('/^[a-z0-9-]+$/', $data['slug'])) {
                $errors[] = 'Slug must contain only lowercase letters, numbers, and hyphens';
            }
        }

        return $errors;
    }

    /**
     * Manage resources - List all resources
     */
    public function resources() {
        $resourceModel = $this->model('Resource');

        // Get filter and search parameters
        $status = $_GET['status'] ?? null;
        $search = $_GET['search'] ?? null;
        $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
        $perPage = 20;
        $offset = ($page - 1) * $perPage;

        // Get resources and total count
        $resources = $resourceModel->getAllResources($status, $search, $perPage, $offset);
        $totalResources = $resourceModel->getResourceCount($status, $search);
        $totalPages = ceil($totalResources / $perPage);

        $data = [
            'title' => 'Manage Resources - Admin Dashboard',
            'resources' => $resources,
            'currentPage' => $page,
            'totalPages' => $totalPages,
            'totalResources' => $totalResources,
            'status' => $status,
            'search' => $search,
            'success' => Session::getFlash('success'),
            'error' => Session::getFlash('error')
        ];

        $this->view('admin/resources', $data);
    }

    /**
     * Create new resource - Show form
     */
    public function createResource() {
        $data = [
            'title' => 'Create New Resource - Admin',
            'csrf_token' => Session::generateCsrfToken(),
            'error' => Session::getFlash('error')
        ];

        $this->view('admin/resource_form', $data);
    }

    /**
     * Store new resource - Handle form submission
     */
    public function storeResource() {
        $baseUrl = $this->getBaseUrl();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . $baseUrl . '/admin/resources');
            exit;
        }

        if (!Session::verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            Session::setFlash('error', 'Invalid request. Please try again.');
            header('Location: ' . $baseUrl . '/admin/createResource');
            exit;
        }

        // Validate input
        $errors = $this->validateResource($_POST);

        if (!empty($errors)) {
            Session::setFlash('error', implode('<br>', $errors));
            header('Location: ' . $baseUrl . '/admin/createResource');
            exit;
        }

        $resourceModel = $this->model('Resource');

        // Prepare resource data
        $resourceData = [
            'title' => trim($_POST['title']),
            'slug' => !empty($_POST['slug']) ? trim($_POST['slug']) : null,
            'description' => trim($_POST['description'] ?? ''),
            'file_path' => $_POST['file_path'],
            'file_size' => (int)$_POST['file_size'],
            'file_type' => $_POST['file_type'],
            'thumbnail' => $_POST['thumbnail'] ?? null,
            'requires_login' => isset($_POST['requires_login']) ? 1 : 0,
            'status' => $_POST['status'] ?? 'draft',
            'author_id' => Session::getUserId()
        ];

        // Create resource
        $resourceId = $resourceModel->createResource($resourceData);

        if ($resourceId) {
            Session::setFlash('success', 'Resource created successfully!');
            header('Location: ' . $baseUrl . '/admin/resources');
        } else {
            Session::setFlash('error', 'Failed to create resource. Please try again.');
            header('Location: ' . $baseUrl . '/admin/createResource');
        }
        exit;
    }

    /**
     * Edit resource - Show form
     */
    public function editResource($id) {
        $baseUrl = $this->getBaseUrl();
        $resourceModel = $this->model('Resource');

        $resource = $resourceModel->getResourceById($id);

        if (!$resource) {
            Session::setFlash('error', 'Resource not found.');
            header('Location: ' . $baseUrl . '/admin/resources');
            exit;
        }

        $data = [
            'title' => 'Edit Resource - Admin',
            'resource' => $resource,
            'csrf_token' => Session::generateCsrfToken(),
            'error' => Session::getFlash('error')
        ];

        $this->view('admin/resource_form', $data);
    }

    /**
     * Update resource - Handle form submission
     */
    public function updateResource($id) {
        $baseUrl = $this->getBaseUrl();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . $baseUrl . '/admin/resources');
            exit;
        }

        if (!Session::verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            Session::setFlash('error', 'Invalid request. Please try again.');
            header('Location: ' . $baseUrl . "/admin/editResource/$id");
            exit;
        }

        // Validate input
        $errors = $this->validateResource($_POST, $id);

        if (!empty($errors)) {
            Session::setFlash('error', implode('<br>', $errors));
            header('Location: ' . $baseUrl . "/admin/editResource/$id");
            exit;
        }

        $resourceModel = $this->model('Resource');

        // Prepare resource data
        $resourceData = [
            'title' => trim($_POST['title']),
            'slug' => !empty($_POST['slug']) ? trim($_POST['slug']) : null,
            'description' => trim($_POST['description'] ?? ''),
            'file_path' => $_POST['file_path'],
            'file_size' => (int)$_POST['file_size'],
            'file_type' => $_POST['file_type'],
            'thumbnail' => $_POST['thumbnail'] ?? null,
            'requires_login' => isset($_POST['requires_login']) ? 1 : 0,
            'status' => $_POST['status'] ?? 'draft'
        ];

        // Update resource
        $success = $resourceModel->updateResource($id, $resourceData);

        if ($success) {
            Session::setFlash('success', 'Resource updated successfully!');
            header('Location: ' . $baseUrl . '/admin/resources');
        } else {
            Session::setFlash('error', 'Failed to update resource. Please try again.');
            header('Location: ' . $baseUrl . "/admin/editResource/$id");
        }
        exit;
    }

    /**
     * Delete resource
     */
    public function deleteResource($id) {
        $baseUrl = $this->getBaseUrl();
        $resourceModel = $this->model('Resource');

        $success = $resourceModel->deleteResource($id);

        if ($success) {
            Session::setFlash('success', 'Resource deleted successfully.');
        } else {
            Session::setFlash('error', 'Failed to delete resource.');
        }

        header('Location: ' . $baseUrl . '/admin/resources');
        exit;
    }

    /**
     * Upload resource file (AJAX)
     */
    public function uploadResourceFile() {
        header('Content-Type: application/json');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['success' => false, 'error' => 'Invalid request method']);
            exit;
        }

        if (!isset($_FILES['file'])) {
            echo json_encode(['success' => false, 'error' => 'No file provided']);
            exit;
        }

        $file = $_FILES['file'];
        $resourceModel = $this->model('Resource');

        // Validate file type
        if (!$resourceModel->validateFileType($file['type'])) {
            echo json_encode(['success' => false, 'error' => 'Invalid file type']);
            exit;
        }

        // Validate file size (max 50MB for resources)
        $maxSize = 50 * 1024 * 1024; // 50MB
        if ($file['size'] > $maxSize) {
            echo json_encode(['success' => false, 'error' => 'File too large. Maximum size is 50MB.']);
            exit;
        }

        // Generate unique filename
        $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
        $filename = uniqid('resource_') . '_' . time() . '.' . $extension;

        // Upload path
        $uploadDir = dirname(__DIR__, 2) . '/public/uploads/resources/';
        $uploadPath = $uploadDir . $filename;

        // Move uploaded file
        if (move_uploaded_file($file['tmp_name'], $uploadPath)) {
            // Return file info with baseUrl prefix
            $baseUrl = $this->getBaseUrl();
            $fileUrl = $baseUrl . '/uploads/resources/' . $filename;

            echo json_encode([
                'success' => true,
                'url' => $fileUrl,
                'filename' => $filename,
                'size' => $file['size'],
                'type' => $file['type']
            ]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Failed to upload file']);
        }

        exit;
    }

    /**
     * Validate resource data
     */
    private function validateResource($data, $excludeId = null) {
        $errors = [];

        // Title validation
        if (empty($data['title'])) {
            $errors[] = 'Title is required';
        } elseif (strlen($data['title']) > 200) {
            $errors[] = 'Title must not exceed 200 characters';
        }

        // File path validation
        if (empty($data['file_path'])) {
            $errors[] = 'File is required';
        }

        // Slug validation (if provided)
        if (!empty($data['slug'])) {
            if (!preg_match('/^[a-z0-9-]+$/', $data['slug'])) {
                $errors[] = 'Slug must contain only lowercase letters, numbers, and hyphens';
            }
        }

        return $errors;
    }

    /**
     * View contact submissions
     */
    public function contacts() {
        $contactModel = $this->model('Contact');
        $submissions = $contactModel->getAllSubmissions();

        $data = [
            'title' => 'Contact Submissions - Admin Dashboard',
            'submissions' => $submissions,
            'success' => Session::getFlash('success'),
            'error' => Session::getFlash('error')
        ];

        $this->view('admin/contacts', $data);
    }

    /**
     * Mark contact as read (AJAX)
     */
    public function markContactRead($id) {
        header('Content-Type: application/json');

        $contactModel = $this->model('Contact');
        $success = $contactModel->markAsRead($id);

        echo json_encode(['success' => $success]);
        exit;
    }

    /**
     * Delete contact submission (AJAX)
     */
    public function deleteContact($id) {
        header('Content-Type: application/json');

        $contactModel = $this->model('Contact');
        $success = $contactModel->deleteSubmission($id);

        echo json_encode(['success' => $success]);
        exit;
    }

    /**
     * Manage newsletter subscribers
     */
    public function subscribers() {
        $subscriberModel = $this->model('Subscriber');

        $subscribers = $subscriberModel->getAllSubscribers();

        // Convert objects to arrays for easier view access
        $subscribersArray = array_map(function($subscriber) {
            return (array) $subscriber;
        }, $subscribers);

        $stats = [
            'total' => $subscriberModel->getCount(),
            'verified' => $subscriberModel->getCount('verified'),
            'pending' => $subscriberModel->getCount('pending'),
            'unsubscribed' => $subscriberModel->getCount('unsubscribed')
        ];

        $data = [
            'title' => 'Newsletter Subscribers - Admin Dashboard',
            'subscribers' => $subscribersArray,
            'stats' => array_merge($stats, [
                'unread_contacts' => $this->model('Contact')->getUnreadCount(),
                'pending_subscribers' => $stats['pending']
            ]),
            'success' => Session::getFlash('success'),
            'error' => Session::getFlash('error')
        ];

        $this->view('admin/subscribers', $data);
    }

    /**
     * Export verified subscribers to CSV
     */
    public function exportSubscribers() {
        $subscriberModel = $this->model('Subscriber');
        $subscribers = $subscriberModel->getAllVerified();

        // Set headers for CSV download
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="subscribers_' . date('Y-m-d') . '.csv"');
        header('Cache-Control: no-cache, no-store, must-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');

        $output = fopen('php://output', 'w');

        // Header row
        fputcsv($output, ['Email', 'Status', 'Subscribed Date', 'Verified Date']);

        // Data rows
        foreach ($subscribers as $subscriber) {
            fputcsv($output, [
                $subscriber->email ?? '',
                $subscriber->status ?? '',
                $subscriber->subscribed_at ?? '',
                $subscriber->verified_at ?? ''
            ]);
        }

        fclose($output);
        exit;
    }

    /**
     * Delete subscriber (AJAX)
     */
    public function deleteSubscriber($id) {
        header('Content-Type: application/json');

        $subscriberModel = $this->model('Subscriber');
        $success = $subscriberModel->deleteSubscriber($id);

        echo json_encode(['success' => $success]);
        exit;
    }
}
