<?php

namespace App\Core;

/** Stores the owner’s recap editions outside the served site. */
final class WorklogRecaps
{
    private string $storageRoot;
    private string $directory;

    public function __construct(int $owner, ?string $storageRoot = null)
    {
        if ($owner < 1) {
            throw new \RuntimeException('workLOG is unavailable.', 503);
        }
        $this->storageRoot = $storageRoot ?? dirname(__DIR__, 3) . '/.worklog-recaps';
        $this->directory = $this->storageRoot . '/' . $owner;
    }

    public function dates(): array
    {
        if (!is_dir($this->directory)) {
            return [];
        }
        $dates = [];
        foreach (new \DirectoryIterator($this->directory) as $file) {
            if ($file->isFile() && preg_match('/^(\d{4}-\d{2}-\d{2})\.json$/D', $file->getFilename(), $match)) {
                $dates[] = $match[1];
            }
        }
        rsort($dates, SORT_STRING);
        return $dates;
    }

    public function edition(string $date): array
    {
        self::validateDate($date);
        $file = $this->directory . '/' . $date . '.json';
        if (!is_file($file)) {
            throw new \RuntimeException('Recap not found.', 404);
        }
        return json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    }

    public function rotateKey(): string
    {
        $key = bin2hex(random_bytes(32));
        $this->write('upload.sha256', hash('sha256', $key));
        return $key;
    }

    public function acceptsKey(string $key): bool
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $key)) {
            return false;
        }
        $file = $this->directory . '/upload.sha256';
        if (!is_file($file)) {
            $file = $this->storageRoot . '/initial-upload.sha256';
        }
        return is_file($file) && hash_equals(trim((string) file_get_contents($file)), hash('sha256', $key));
    }

    public function save(string $date, string $html): void
    {
        self::validateDate($date);
        $document = new \DOMDocument();
        if (!$document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            throw new \RuntimeException('Could not read the recap HTML.', 422);
        }
        $xpath = new \DOMXPath($document);
        $main = $xpath->query('//main[@id="top"]')->item(0);
        $time = $main ? $xpath->query('./header//time', $main)->item(0) : null;
        if (!$time || $time->getAttribute('datetime') !== $date) {
            throw new \RuntimeException('The issue date must match the recap.', 422);
        }

        $metrics = [];
        foreach ($xpath->query('./dl/div', $main) as $metric) {
            $label = trim($xpath->evaluate('string(./dt)', $metric));
            $value = trim($xpath->evaluate('string(./dd)', $metric));
            $metrics[] = ['label' => $label, 'value' => $value];
        }
        $sections = [];
        foreach ($xpath->query('./section[h2 or header/h2]', $main) as $section) {
            $rows = [];
            foreach ($xpath->query('./ul/li', $section) as $row) {
                $links = [];
                foreach ($xpath->query('.//a[@href]', $row) as $link) {
                    $url = $link->getAttribute('href');
                    if (filter_var($url, FILTER_VALIDATE_URL) && parse_url($url, PHP_URL_SCHEME) === 'https'
                        && parse_url($url, PHP_URL_USER) === null) {
                        $links[] = ['label' => trim($link->textContent), 'url' => $url];
                    }
                }
                // Keep the link labels out of the description when rendered separately.
                foreach (iterator_to_array($xpath->query('.//p//a', $row)) as $link) {
                    $link->parentNode->removeChild($link);
                }
                $rows[] = [
                    'label' => trim($xpath->evaluate('string(./span)', $row)),
                    'title' => trim($xpath->evaluate('string(.//h3)', $row)),
                    'description' => trim($xpath->evaluate('string(.//p)', $row)),
                    'links' => $links,
                ];
            }
            $sections[] = [
                'title' => trim($xpath->evaluate('string((./h2 | ./header/h2)[1])', $section)),
                'meta' => trim($xpath->evaluate('string(./header/p)', $section)),
                'paragraphs' => array_map(static fn($p) => trim($p->textContent), iterator_to_array($xpath->query('./p', $section))),
                'rows' => $rows,
            ];
        }
        if (!$sections || !$metrics) {
            throw new \RuntimeException('The recap needs a metrics strip and report sections.', 422);
        }
        $edition = [
            'date' => $date,
            'metrics' => $metrics,
            'provenance' => trim($xpath->evaluate('string(./p[@id="snapshot"])', $main)),
            'sections' => $sections,
        ];
        $this->write($date . '.json', json_encode($edition, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    private static function validateDate(string $date): void
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts)
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            throw new \RuntimeException('Invalid recap date.', 422);
        }
    }

    private function write(string $name, string $contents): void
    {
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new \RuntimeException('Recap storage is unavailable.', 503);
        }
        $temporary = tempnam($this->directory, '.recap-');
        if ($temporary === false) {
            throw new \RuntimeException('Recap storage is unavailable.', 503);
        }
        try {
            chmod($temporary, 0600);
            if (file_put_contents($temporary, $contents) !== strlen($contents)
                || !rename($temporary, $this->directory . '/' . $name)) {
                throw new \RuntimeException('Could not save the recap.', 503);
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }
}
