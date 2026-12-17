<?php

declare(strict_types=1);

use Montala\ResourceSpace\SearchProviderCandidateBatch;
use Montala\ResourceSpace\SearchProviderCandidateSource;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

command_line_only();

// RS_BENCHMARK=700 composer test:performance. Measure Core filtering separately from remote index latency.
return (static function (): bool {
    ResourceSpaceTestEnvironment::guardDatabaseName($GLOBALS['mysql_db']);
    $base = (int) ps_value('SELECT COALESCE(MAX(ref), 0) AS value FROM resource', [], 0);
    $size = SEARCH_CANDIDATE_BATCH_SIZE * SEARCH_CANDIDATE_MAX_BATCHES;
    $refs = range($base + 1, $base + $size);
    $previous = $GLOBALS['config_show_performance_footer'];
    try {
        foreach (array_chunk($refs, 250) as $chunk) {
            $params = [];
            foreach ($chunk as $ref) {
                array_push($params, 'i', $ref, 'i', ($ref - $base) % 10 === 0 ? 2 : 0);
            }
            ps_query(
                'INSERT INTO resource (ref, resource_type, archive, access, no_file) VALUES '
                    . implode(', ', array_fill(0, count($chunk), '(?, 1, ?, 0, 1)')),
                $params
            );
        }
        $GLOBALS['config_show_performance_footer'] = true;
        foreach ([0, 2] as $archive) {
            $ctx = search_context_create(['archive' => (string) $archive, 'fetchrows' => [0, 20]]);
            $query = search_query_base(search_parse('candidatebenchmark'), $ctx);
            foreach ([250, 1000, $size] as $count) {
                $expected = array_values(array_filter(
                    array_slice($refs, 0, $count),
                    static fn (int $ref): bool => (($ref - $base) % 10 === 0) === ($archive === 2)
                ));
                $times = [];
                for ($run = 0; $run < 6; $run++) {
                    $source = new class (array_slice($refs, 0, $count)) implements SearchProviderCandidateSource {
                        private int $offset = 0;

                        /** @param int[] $refs Ordered synthetic matches */
                        public function __construct(private array $refs)
                        {
                        }

                        /** @inheritDoc */
                        public function nextBatch(int $limit): SearchProviderCandidateBatch
                        {
                            $batch = array_slice($this->refs, $this->offset, $limit);
                            $this->offset += count($batch);
                            return new SearchProviderCandidateBatch($batch, $this->offset === count($this->refs));
                        }
                    };
                    $queries = $GLOBALS['querycount'];
                    $start = hrtime(true);
                    $result = search_provider_candidates($source, $query, $ctx);
                    $ms = (hrtime(true) - $start) / 1000000;
                    $queries = $GLOBALS['querycount'] - $queries;
                    if (
                        $result === false || $result['total'] !== count($expected)
                        || array_map('intval', array_column($result['data'], 'ref')) !== array_slice($expected, 0, 20)
                    ) {
                        throw new RuntimeException('Incorrect candidate benchmark page or total');
                    }
                    if ($run > 0) {
                        $times[] = $ms;
                    }
                }
                sort($times);
                echo sprintf(
                    "%d candidates, %d visible, %d queries, %.2f ms median\n",
                    $count,
                    count($expected),
                    $queries,
                    $times[2]
                );
            }
        }
    } finally {
        $GLOBALS['config_show_performance_footer'] = $previous;
        ps_query('DELETE FROM resource WHERE ref BETWEEN ? AND ?', ['i', $refs[0], 'i', end($refs)]);
    }
    return true;
})();
