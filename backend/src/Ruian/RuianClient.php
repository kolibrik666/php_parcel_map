<?php
declare(strict_types=1);

namespace App\Ruian;

use App\Http\FileCache;
use App\Http\HttpClient;
use App\Http\Request;
use App\Http\TaskRunner;
use App\Http\UpstreamUnavailable;
use Generator;

/**
 * Open RÚIAN data from the ČÚZK ArcGIS REST service. Layers used: 1 address point, 3 building, 4 street, 5 parcel,
 * 7 cadastral area, 8 city district, 11 part of municipality, 12 municipality, 30–67 nature protection.
 * Valid answers are cached; an error or no answer throws UpstreamUnavailable.
 */
final class RuianClient
{
    public const URL = 'https://ags.cuzk.cz/arcgis/rest/services/RUIAN/MapServer';

    private readonly TaskRunner $tasks;
    /** @var array<int, array<string, array<int|string, string>>> */
    private array $domains = [];

    public function __construct(
        private readonly HttpClient $http,
        private readonly FileCache $cache,
    ) {
        $this->tasks = new TaskRunner($this->fetchAll(...));
    }

    /** @param array<string, string|int|float> $params */
    public static function query(int $layer, array $params): Request
    {
        return new Request(self::URL . "/$layer/query?" . http_build_query($params + ['f' => 'json']));
    }

    /** identify over several layers at once, sent as a POST because a parcel outline can exceed URL limits. */
    public static function identify(array $params): Request
    {
        return new Request(self::URL . '/identify', http_build_query($params + ['f' => 'json']));
    }

    /** Request for the names of features by code (municipalities, streets, …), null when there are no codes. */
    public static function namesQuery(int $layer, array $codes): ?Request
    {
        $codes = array_values(array_unique(array_filter($codes)));
        return $codes
            ? self::query($layer, ['where' => 'kod IN (' . implode(',', $codes) . ')', 'outFields' => 'kod,nazev', 'returnGeometry' => 'false'])
            : null;
    }

    /** @return array<int, string> code => name, from a namesQuery answer */
    public static function names(?array $answer): array
    {
        return array_column(self::attributes($answer), 'nazev', 'kod');
    }

    /** @return list<array<string, mixed>> the attributes of each feature in a query answer */
    public static function attributes(?array $answer): array
    {
        return array_column($answer['features'] ?? [], 'attributes');
    }

    /**
     * RÚIAN's LIKE is case-sensitive: also try the pattern with a capital first letter.
     * $pattern must already be validated (letters, digits, spaces, . , / - and the % the caller adds).
     */
    public static function likeAnyCase(string $field, string $pattern): string
    {
        $patterns = array_unique([$pattern, CzechText::capitalizeFirst($pattern)]);
        return implode(' OR ', array_map(fn($p) => "$field LIKE '$p'", $patterns));
    }

    /**
     * JSON answers for several requests, fetched together and keys kept; a null request gives null.
     *
     * @param array<array-key, ?Request> $requests
     * @return array<array-key, ?array>
     */
    public function fetchAll(array $requests): array
    {
        $answers = [];
        $misses = [];
        foreach ($requests as $key => $request) {
            if ($request === null) {
                $answers[$key] = null;
            } elseif (($cached = $this->cache->get($request->cacheKey())) !== null) {
                $answers[$key] = json_decode($cached, true);
            } else {
                $misses[$key] = $request;
            }
        }
        foreach ($this->http->sendAll($misses) as $key => $body) {
            $data = $body === null ? null : json_decode($body, true);
            if (!is_array($data) || isset($data['error'])) {
                throw new UpstreamUnavailable('Služba ČÚZK neodpovídá');
            }
            $this->cache->set($misses[$key]->cacheKey(), $body);
            $answers[$key] = $data;
        }
        return array_replace(array_fill_keys(array_keys($requests), null), $answers);
    }

    public function fetch(Request $request): array
    {
        return $this->fetchAll([$request])[0];
    }

    /** @return list<array> features of one layer query */
    public function select(int $layer, array $params): array
    {
        return $this->fetch(self::query($layer, $params))['features'] ?? [];
    }

    /**
     * Code → name tables of a layer (druh pozemku, typ stavby, …) from its metadata.
     * @return array<string, array<int|string, string>> field => code => name
     */
    public function domains(int $layer): array
    {
        if (!isset($this->domains[$layer])) {
            $tables = [];
            foreach ($this->fetch(new Request(self::URL . "/$layer?f=json"))['fields'] as $field) {
                foreach ($field['domain']['codedValues'] ?? [] as $value) {
                    $tables[$field['name']][$value['code']] = $value['name'];
                }
            }
            $this->domains[$layer] = $tables;
        }
        return $this->domains[$layer];
    }

    /** @see TaskRunner::runAll() */
    public function runAll(array $tasks): array
    {
        return $this->tasks->runAll($tasks);
    }

    public function run(Generator $task): mixed
    {
        return $this->tasks->run($task);
    }
}
