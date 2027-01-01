<?php
namespace App\Core\Mcp\Tools;

use App\Core\Mcp\Tool;
use App\Core\Mcp\ToolError;
use App\Models\OAuth;
use App\Models\Project;
use App\Models\Worklog;

require_once dirname(__DIR__, 3) . '/models/BaseModel.php';
require_once dirname(__DIR__, 3) . '/models/Project.php';
require_once dirname(__DIR__, 3) . '/models/Worklog.php';
require_once __DIR__ . '/BlogTools.php';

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
            new Tool('save_project', 'Save a project',
                'Creates a draft portfolio project, or changes the text of an existing one given its id. Changing a published project changes the live page straight away, '
                . 'and its title cannot be changed here because that would change its address. Status and images cannot be changed. '
                . 'A new project needs title, content and category_id (from list_categories_tags). Fields you leave out stay as they are. '
                . 'Content is HTML; scripts, frames, forms and event attributes are removed. Content that does not start with a tag is shown as plain text.',
                ['id' => ['description' => 'A project to change. Leave out to create a draft.'] + Tool::RECORD,
                    'title' => ['type' => 'string', 'maxLength' => 100], 'content' => ['type' => 'string', 'maxLength' => 200000, 'description' => 'HTML body.'],
                    'description' => ['type' => 'string', 'maxLength' => 2000, 'description' => 'Short summary for the project list.'],
                    'category_id' => ['description' => 'From list_categories_tags.'] + Tool::RECORD,
                    'client' => ['type' => 'string', 'maxLength' => 100], 'technologies' => ['type' => 'string', 'maxLength' => 255, 'description' => 'Comma-separated.'],
                    'completion_date' => Tool::DATE,
                    'project_url' => ['type' => 'string', 'maxLength' => 255, 'pattern' => '^(https?:\/\/\S+)?$', 'description' => 'https address, or an empty string to remove it.'],
                    'github_url' => ['type' => 'string', 'maxLength' => 255, 'pattern' => '^(https?:\/\/\S+)?$', 'description' => 'https address, or an empty string to remove it.']],
                [], $this->save(...), ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false]),
        ];
    }

    private function save(array $arguments): array {
        $projects = new Project();
        $fields = array_filter(array_diff_key($arguments, ['id' => 1]), fn($v) => $v !== null);
        foreach (['title', 'description', 'client', 'technologies', 'project_url', 'github_url'] as $name) if (isset($fields[$name])) $fields[$name] = trim($fields[$name]);
        if (isset($fields['title']) && $fields['title'] === '') throw new ToolError('title cannot be empty.');
        if (isset($fields['completion_date'])) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $fields['completion_date']);
            if (!$date || $date->format('Y-m-d') !== $fields['completion_date']) throw new ToolError('completion_date must be a real date, YYYY-MM-DD.');
        }
        BlogTools::plain($fields, ['title', 'description', 'client', 'technologies']);
        if (isset($fields['content'])) $fields['content'] = BlogTools::content($fields['content']);
        if (isset($fields['category_id']) && !in_array($fields['category_id'], array_map(fn($c) => (int) $c['id'], $projects->getCategories() ?: []), true)) {
            throw new ToolError('No project category has this ID. Use list_categories_tags.');
        }
        if ($arguments['id'] === null) {
            foreach (['title', 'content', 'category_id'] as $name) if (!isset($fields[$name])) throw new ToolError("A new project needs $name.");
            $id = $projects->createProject($fields + ['author_id' => Worklog::ownerId(), 'status' => 'draft', 'is_featured' => 0, 'slug' => null]);
            if (!$id) throw new \RuntimeException('Project could not be created.');
            $id = (int) $id;
        } else {
            $id = $arguments['id'];
            $current = $projects->getProjectById($id);
            if (!$current) throw new ToolError('No project has this ID. Use list_projects to find it.');
            if (!$fields) throw new ToolError('Give at least one field to change.');
            if ($current['status'] !== 'draft' && isset($fields['title']) && $fields['title'] !== $current['title']) {
                throw new ToolError('This project is published: changing its title would change its address. Rename it in the admin.');
            }
            // updateProject keeps every field not given; status is never passed, so it stays as it is.
            if (!$projects->updateProject($id, $fields)) throw new \RuntimeException('Project could not be saved.');
        }
        return ['project' => self::shape($projects->getProjectById($id)) + ['edit_url' => OAuth::issuer() . '/admin/editProject/' . $id]];
    }

    private static function shape(array $project): array {
        return ['id' => (int) $project['id'], 'title' => $project['title'], 'status' => $project['status'], 'category' => $project['category_name'], 'description' => $project['description'],
            'client' => $project['client'], 'technologies' => $project['technologies'], 'completion_date' => $project['completion_date'], 'is_featured' => (bool) $project['is_featured'],
            'updated_at' => $project['updated_at'], 'url' => $project['status'] === 'published' ? OAuth::issuer() . '/projects/detail/' . $project['slug'] : null];
    }
}
