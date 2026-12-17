<?php
namespace App\Core\Mcp\Tools;

use App\Core\Mcp\Tool;
use App\Core\Mcp\ToolError;
use App\Models\OAuth;
use App\Models\Project;

require_once dirname(__DIR__, 3) . '/models/BaseModel.php';
require_once dirname(__DIR__, 3) . '/models/Project.php';

final class ProjectTools {
    /** @return Tool[] */
    public function tools(): array {
        return [
            new Tool('list_projects', 'List projects', 'Lists portfolio projects, including drafts, newest first. Use get_project for the full text.',
                ['status' => ['type' => 'string', 'enum' => ['draft', 'published']], 'search' => ['type' => 'string', 'description' => 'Text to find in the title, description or technologies.'], 'limit' => Tool::LIMIT],
                [], function (array $arguments): array {
                    $projects = new Project();
                    return ['total' => (int) $projects->getProjectCount($arguments['status'], null, $arguments['search']),
                        'projects' => array_map(self::shape(...), $projects->getAllProjects($arguments['status'], null, $arguments['search'], $arguments['limit']))];
                }),
            new Tool('get_project', 'Read a project', 'Returns one portfolio project, including drafts, with its HTML content and links.', ['id' => Tool::RECORD], ['id'], function (array $arguments): array {
                $project = (new Project())->getProjectById($arguments['id']);
                if (!$project) throw new ToolError('No project has this ID. Use list_projects to find it.');
                return ['project' => self::shape($project) + ['content' => $project['content'], 'project_url' => $project['project_url'], 'github_url' => $project['github_url'], 'images' => count($project['images'])]];
            }),
        ];
    }

    private static function shape(array $project): array {
        return ['id' => (int) $project['id'], 'title' => $project['title'], 'status' => $project['status'], 'category' => $project['category_name'], 'description' => $project['description'],
            'client' => $project['client'], 'technologies' => $project['technologies'], 'completion_date' => $project['completion_date'], 'is_featured' => (bool) $project['is_featured'],
            'updated_at' => $project['updated_at'], 'url' => $project['status'] === 'published' ? OAuth::issuer() . '/projects/detail/' . $project['slug'] : null];
    }
}
