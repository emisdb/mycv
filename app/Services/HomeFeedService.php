<?php

namespace App\Services;

use App\Models\Feeds\FeedInterface;
use Illuminate\Support\Facades\Route;
use RuntimeException;

/**
 * Home page content (paragraphs of mini-markup + popup cards) kept in a
 * git-tracked JSON file. The markup checks mirror App\Services\DataParser,
 * so anything that passes renders on `/` without errors.
 */
class HomeFeedService
{
    /** w3.css colour => [background, text] */
    public const COLORS = [
        'red' => ['#f44336', '#fff'],
        'pink' => ['#e91e63', '#fff'],
        'purple' => ['#9c27b0', '#fff'],
        'deep-purple' => ['#673ab7', '#fff'],
        'indigo' => ['#3f51b5', '#fff'],
        'blue' => ['#2196F3', '#fff'],
        'light-blue' => ['#87CEEB', '#000'],
        'cyan' => ['#00bcd4', '#000'],
        'aqua' => ['#00ffff', '#000'],
        'teal' => ['#009688', '#fff'],
        'green' => ['#4CAF50', '#fff'],
        'light-green' => ['#8bc34a', '#000'],
        'lime' => ['#cddc39', '#000'],
        'sand' => ['#fdf5e6', '#000'],
        'khaki' => ['#f0e68c', '#000'],
        'yellow' => ['#ffeb3b', '#000'],
        'amber' => ['#ffc107', '#000'],
        'orange' => ['#ff9800', '#000'],
        'deep-orange' => ['#ff5722', '#fff'],
        'blue-gray' => ['#607d8b', '#fff'],
        'brown' => ['#795548', '#fff'],
        'light-gray' => ['#f1f1f1', '#000'],
        'gray' => ['#9e9e9e', '#000'],
        'dark-gray' => ['#616161', '#fff'],
        'pale-red' => ['#ffdddd', '#000'],
        'pale-yellow' => ['#ffffcc', '#000'],
        'pale-green' => ['#ddffdd', '#000'],
        'pale-blue' => ['#ddffff', '#000'],
        'black' => ['#000', '#fff'],
        'white' => ['#fff', '#000'],
    ];

    private string $path;

    public function __construct(?string $path = null)
    {
        $this->path = $path ?? resource_path('data/home.json');
    }

    public function paragraphs(): array
    {
        return $this->read()['paragraphs'];
    }

    public function cards(): array
    {
        return $this->read()['cards'];
    }

    public function card(string $name): ?array
    {
        foreach ($this->cards() as $card) {
            if ($card['name'] === $name) {
                return $card;
            }
        }

        return null;
    }

    public function names(): array
    {
        return array_column($this->cards(), 'name');
    }

    /** Paragraph numbers (1-based) that reference the card. */
    public function referencedBy(string $name): array
    {
        $numbers = [];
        foreach ($this->paragraphs() as $i => $text) {
            if (strpos($text, "<$name>") !== false || strpos($text, "[$name]") !== false) {
                $numbers[] = $i + 1;
            }
        }

        return $numbers;
    }

    /**
     * Linkable routes: named, GET, no parameters.
     */
    public function routes(): array
    {
        $names = [];
        foreach (Route::getRoutes() as $route) {
            $name = $route->getName();
            if ($name && in_array('GET', $route->methods(), true) && !$route->parameterNames()
                && strpos($name, 'admin.') !== 0) {
                $names[] = $name;
            }
        }
        sort($names);

        return array_values(array_unique($names));
    }

    /**
     * Saves a card. When $original is given and the name changed, references
     * in paragraphs are renamed too.
     */
    public function saveCard(array $card, ?string $original = null): void
    {
        $this->update(function (array $data) use ($card, $original) {
            $key = $original ?? $card['name'];
            $index = array_search($key, array_column($data['cards'], 'name'), true);
            if ($index === false) {
                $data['cards'][] = $card;
            } else {
                $data['cards'][$index] = $card;
            }
            if ($original !== null && $original !== $card['name']) {
                $data['paragraphs'] = array_map(function ($text) use ($original, $card) {
                    return str_replace(["<$original>", "[$original]"], ["<{$card['name']}>", "[{$card['name']}]"], $text);
                }, $data['paragraphs']);
            }

            return $data;
        });
    }

    public function deleteCard(string $name): void
    {
        $this->update(function (array $data) use ($name) {
            $data['cards'] = array_values(array_filter($data['cards'], function ($card) use ($name) {
                return $card['name'] !== $name;
            }));

            return $data;
        });
    }

    /** $index is 0-based; null appends. */
    public function saveParagraph(string $text, ?int $index = null): void
    {
        $this->update(function (array $data) use ($text, $index) {
            if ($index === null) {
                $data['paragraphs'][] = $text;
            } else {
                $data['paragraphs'][$index] = $text;
            }

            return $data;
        });
    }

    public function deleteParagraph(int $index): void
    {
        $this->update(function (array $data) use ($index) {
            array_splice($data['paragraphs'], $index, 1);

            return $data;
        });
    }

    public function moveParagraph(int $index, int $to): void
    {
        $this->update(function (array $data) use ($index, $to) {
            $to = max(0, min($to, count($data['paragraphs']) - 1));
            $moved = array_splice($data['paragraphs'], $index, 1);
            array_splice($data['paragraphs'], $to, 0, $moved);

            return $data;
        });
    }

    /**
     * Runs the frontend parser over arbitrary content (used for previews).
     *
     * @return array [parsed paragraphs, cards]
     */
    public function parse(array $paragraphs, ?array $cards = null): array
    {
        $cards = $cards ?? $this->cards();

        return (new DataParser(new class($paragraphs, $cards) implements FeedInterface {
            private array $text;
            private array $data;

            public function __construct(array $text, array $data)
            {
                $this->text = $text;
                $this->data = $data;
            }

            public function getData(): array
            {
                return $this->data;
            }

            public function getText(): array
            {
                return $this->text;
            }
        }))->handle();
    }

    /** Parsed label tokens of a card's button, as the frontend renders them. */
    public function buttonLabel(array $card, ?array $cards = null): array
    {
        $cards = array_values(array_filter($cards ?? $this->cards(), function ($c) use ($card) {
            return $c['name'] !== $card['name'];
        }));
        [$parsed] = $this->parse(["<{$card['name']}>"], array_merge($cards, [$card]));
        foreach ($parsed[0] as $token) {
            if ($token['type'] === 'pop') {
                return $token['text']['text'];
            }
        }

        return [];
    }

    /**
     * Problems that would break or garble a paragraph on `/`.
     *
     * @param string[] $names card names that `<key>` / `[key]` may reference
     */
    public function paragraphErrors(string $text, array $names): array
    {
        return $this->scan($text, '<>', $names, true);
    }

    /** Button labels support plain text and `<@badge>` only. */
    public function labelErrors(string $text): array
    {
        return $this->scan($text, '<>', [], false);
    }

    /**
     * Mirrors DataParser::breakParagraph()/getType()/breakList().
     */
    private function scan(string $text, string $brackets, array $names, bool $full): array
    {
        [$open, $close] = [$brackets[0], $brackets[1]];
        $errors = [];
        $pieces = explode($open, $text);
        if (strpos($pieces[0], $close) !== false) {
            $errors[] = "Stray “{$close}” — “{$open}” and “{$close}” are reserved for tokens.";
        }
        foreach (array_slice($pieces, 1) as $piece) {
            $pos = strpos($piece, $close);
            if ($pos === false) {
                $errors[] = "Unclosed “{$open}" . $this->excerpt($piece) . "”.";
                continue;
            }
            if ($pos === 0) {
                $errors[] = "Empty token “{$open}{$close}”.";
                continue;
            }
            if (strpos(substr($piece, $pos + 1), $close) !== false) {
                $errors[] = "Stray “{$close}” after “{$open}" . $this->excerpt(substr($piece, 0, $pos)) . "{$close}”.";
            }
            $token = substr($piece, 0, $pos);
            $shown = $open . $this->excerpt($token) . $close;
            $errors = array_merge($errors, $this->tokenErrors($token, $shown, $names, $full, $brackets === '<>'));
        }

        return $errors;
    }

    private function tokenErrors(string $token, string $shown, array $names, bool $full, bool $topLevel): array
    {
        switch ($token[0]) {
            case '@':
                return trim(substr($token, 1)) === '' ? ["Badge “{$shown}” is empty."] : [];
            case 'i':
                if (!$full || !$topLevel) {
                    return ["List “{$shown}” is not allowed here."];
                }

                return $this->listErrors(substr(str_replace("\n", '', $token), 1), $shown, $names);
            case 'a':
                if (!$full) {
                    return ["Link “{$shown}” is not allowed here — only text and <@badges>."];
                }
                if (!preg_match('/^a\.(\S+) (.*\S.*)$/s', $token, $m)) {
                    return ["Link “{$shown}” must look like <a.route text>."];
                }

                return $this->routeErrors($m[1], $shown);
            default:
                if (!$full) {
                    return ["Card button “{$shown}” is not allowed here — only text and <@badges>."];
                }

                return in_array($token, $names, true) ? [] : ["“{$shown}”: there is no card named “{$token}”."];
        }
    }

    private function listErrors(string $body, string $shown, array $names): array
    {
        $errors = [];
        $items = explode('[[', $body);
        if (trim($items[0]) !== '') {
            $errors[] = "List “{$shown}”: text outside [[…]] is dropped.";
        }
        if (count($items) === 1) {
            $errors[] = "List “{$shown}” has no [[items]].";
        }
        foreach (array_slice($items, 1) as $item) {
            $pos = strpos($item, ']]');
            if ($pos === false) {
                $errors[] = "List “{$shown}”: unclosed item “[[" . $this->excerpt($item) . "”.";
                continue;
            }
            if ($pos === 0) {
                $errors[] = "List “{$shown}” has an empty item “[[]]” (it is dropped).";
                continue;
            }
            if (trim(substr($item, $pos + 2)) !== '') {
                $errors[] = "List “{$shown}”: text after an item's “]]” is dropped — end a token inside an item with a space before “]]”.";
            }
            $errors = array_merge($errors, $this->scan(substr($item, 0, $pos), '[]', $names, true));
        }

        return $errors;
    }

    private function routeErrors(string $name, string $shown): array
    {
        if (!Route::has($name)) {
            return ["Link “{$shown}”: there is no route named “{$name}”."];
        }
        try {
            route($name);
        } catch (\Throwable $e) {
            return ["Link “{$shown}”: route “{$name}” needs parameters."];
        }

        return [];
    }

    private function excerpt(string $text): string
    {
        $text = preg_replace('/\s+/', ' ', $text);

        return mb_strlen($text) > 40 ? mb_substr($text, 0, 40) . '…' : $text;
    }

    private function read(): array
    {
        $json = @file_get_contents($this->path);
        if ($json === false) {
            throw new RuntimeException("Cannot read {$this->path}");
        }

        return $this->decode($json);
    }

    private function decode(string $json): array
    {
        $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        return [
            'paragraphs' => array_values($data['paragraphs'] ?? []),
            'cards' => array_values($data['cards'] ?? []),
        ];
    }

    /**
     * Locked read-modify-write in place (keeps the file's owner and git history tidy).
     */
    private function update(callable $change): void
    {
        $handle = fopen($this->path, 'c+');
        if ($handle === false || !flock($handle, LOCK_EX)) {
            throw new RuntimeException("Cannot lock {$this->path}");
        }
        try {
            $data = $change($this->decode(stream_get_contents($handle)));
            $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, $json);
            fflush($handle);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
