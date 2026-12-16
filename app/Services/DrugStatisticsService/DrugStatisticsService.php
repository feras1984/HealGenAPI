<?php

namespace App\Services\DrugStatisticsService;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class DrugStatisticsService
{
    public const CONFIRMED_STATUSES = ['Confirmed', 'SentToHIS'];
    public const PENDING_STATUSES = [
        'Imported',
        'Awaiting Inspection',
        'Inspector Accepted',
        'Awaiting Supervisor',
    ];

    private const TOP_TREND_PALETTE = [
        '#ef4444',
        '#f97316',
        '#8b5cf6',
        '#0ea5e9',
        '#10b981',
    ];

    private const NEGATIVE_EXACT_VALUES = [
        'negative' => true,
        'neg' => true,
        'neg.' => true,
        'normal' => true,
        'non-reactive' => true,
        'nonreactive' => true,
        'non-positive' => true,
        'nonpositive' => true,
        'not detected' => true,
        'undetected' => true,
        'absent' => true,
        'clear' => true,
        'pass' => true,
        'none' => true,
        'سلبي' => true,
        'سالب' => true,
        'طبيعي' => true,
    ];

    private const EMPTY_VALUES = [
        '' => true,
        '-' => true,
        '--' => true,
        'n/a' => true,
        'na' => true,
        'null' => true,
        'undefined' => true,
    ];

    /**
     * Classify a single result string identically to frontend TestResultSummaryHelper.
     *
     * @return 'empty'|'negative'|'positive'|'abnormal'
     */
    public function classifyResultValue(?string $raw): string
    {
        $normalized = preg_replace('/\s+/u', ' ', mb_strtolower(trim((string) ($raw ?? ''))));
        $normalized = $normalized ?? '';

        if (isset(self::EMPTY_VALUES[$normalized])) {
            return 'empty';
        }

        if ($normalized === '(-)' || $normalized === '[-]') {
            return 'negative';
        }

        if ($normalized === '+' || $normalized === '(+)' || $normalized === '[+]') {
            return 'positive';
        }

        $negativeCandidate = $this->stripDecorator($normalized, '-');
        if (isset(self::NEGATIVE_EXACT_VALUES[$negativeCandidate])) {
            return 'negative';
        }

        $positiveCandidate = $this->stripDecorator($normalized, '+');
        if (
            $positiveCandidate === 'pos'
            || $positiveCandidate === 'pos.'
            || $positiveCandidate === 'positive'
            || $positiveCandidate === 'إيجابي'
            || $positiveCandidate === 'موجب'
            || str_contains($positiveCandidate, 'non-negative')
            || str_contains($positiveCandidate, 'nonnegative')
            || (str_contains($positiveCandidate, 'positive') && !str_contains($positiveCandidate, 'non-positive') && !str_contains($positiveCandidate, 'nonpositive'))
            || (str_contains($positiveCandidate, 'reactive') && !str_contains($positiveCandidate, 'non-reactive') && !str_contains($positiveCandidate, 'nonreactive'))
            || (str_contains($positiveCandidate, 'detected') && !str_contains($positiveCandidate, 'not detected') && !str_contains($positiveCandidate, 'undetected'))
        ) {
            return 'positive';
        }

        return 'abnormal';
    }

    private function stripDecorator(string $value, string $sign): string
    {
        $escaped = preg_quote($sign, '/');
        $stripped = preg_replace('/^(?:\(\s*' . $escaped . '\s*\)|\[\s*' . $escaped . '\s*\])\s*/u', '', $value) ?? $value;
        $stripped = preg_replace('/\s*(?:\(\s*' . $escaped . '\s*\)|\[\s*' . $escaped . '\s*\])$/u', '', $stripped) ?? $stripped;
        $stripped = preg_replace('/\s+/u', ' ', $stripped) ?? $stripped;

        return trim($stripped);
    }

    /**
     * Build complete drug statistics across all locations and per location.
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function getStatistics(array $filters = []): array
    {
        $locationFilter = $filters['locationId'] ?? null;
        $dateFrom = !empty($filters['dateFrom']) ? trim((string) $filters['dateFrom']) : null;
        $dateTo = !empty($filters['dateTo']) ? trim((string) $filters['dateTo']) : null;
        $statusScope = strtolower(trim((string) ($filters['statusScope'] ?? 'all')));
        if (!in_array($statusScope, ['all', 'confirmed', 'pending'], true)) {
            $statusScope = 'all';
        }
        $drugCodeFilter = !empty($filters['drugCode']) && is_string($filters['drugCode'])
            ? strtoupper(trim($filters['drugCode']))
            : null;
        if ($drugCodeFilter === '') {
            $drugCodeFilter = null;
        }

        // 1. Load reference locations (1 query)
        $locationsQuery = DB::table('locations')->select(['id', 'name', 'code'])->orderBy('name');
        if ($locationFilter !== null && $locationFilter !== '' && $locationFilter !== 'unassigned' && is_numeric($locationFilter)) {
            $locationsQuery->where('id', (int) $locationFilter);
        } elseif ($locationFilter === 'unassigned') {
            $locationsQuery->whereRaw('1 = 0');
        }
        $allLocationRows = $locationsQuery->get();

        $locationBuckets = [];
        foreach ($allLocationRows as $loc) {
            $locKey = 'loc:' . (int) $loc->id;
            $locationBuckets[$locKey] = $this->initLocationBucket(
                (int) $loc->id,
                (string) $loc->name,
                (string) $loc->code,
                false
            );
        }

        // 2. Single joined query for all filtered PatientTests rows (1 query, zero N+1, zero live drugs join)
        $rowsQuery = DB::table('PatientTests as pt')
            ->join('PatientHeader as ph', 'ph.Id', '=', 'pt.PatientHeaderId')
            ->leftJoin('devices as dev', 'dev.id', '=', 'ph.DeviceId')
            ->leftJoin('locations as loc', 'loc.id', '=', 'dev.location_id')
            ->select([
                'pt.Id as test_id',
                'pt.PatientHeaderId as header_id',
                'pt.Substance as substance',
                'pt.DrugName as drug_name',
                'pt.CutOff as drug_cut_off',
                'pt.SoftwareResult as software_result',
                'pt.VisualResult as visual_result',
                'ph.Status as header_status',
                'ph.DateTime as device_datetime',
                'ph.CreatedAt as header_created_at',
                'loc.id as location_id',
                'loc.name as location_name',
                'loc.code as location_code',
            ])
            ->orderByDesc('pt.Id');

        if ($locationFilter === 'unassigned') {
            $rowsQuery->whereNull('dev.location_id');
        } elseif ($locationFilter !== null && $locationFilter !== '' && is_numeric($locationFilter)) {
            $rowsQuery->where('loc.id', (int) $locationFilter);
        }

        if ($dateFrom !== null) {
            $rowsQuery->whereDate('ph.CreatedAt', '>=', $dateFrom);
        }

        if ($dateTo !== null) {
            $rowsQuery->whereDate('ph.CreatedAt', '<=', $dateTo);
        }

        if ($statusScope === 'confirmed') {
            $rowsQuery->whereIn('ph.Status', self::CONFIRMED_STATUSES);
        } elseif ($statusScope === 'pending') {
            $rowsQuery->whereIn('ph.Status', self::PENDING_STATUSES);
        }

        if ($drugCodeFilter !== null) {
            $expr = DB::getDriverName() === 'sqlsrv'
                ? 'UPPER(LTRIM(RTRIM(pt.Substance)))'
                : 'UPPER(TRIM(pt.Substance))';
            $rowsQuery->whereRaw("{$expr} = ?", [$drugCodeFilter]);
        }

        $rows = $rowsQuery->get();

        // 3. Single linear aggregation pass
        $globalSamples = [];
        $globalPositiveSamples = [];
        $totalDrugTests = 0;
        $totalPositive = 0;
        $totalNegative = 0;
        $totalAbnormal = 0;
        $swVisComparable = 0;
        $swVisAgreed = 0;

        $globalDrugs = [];
        $timeSeriesBuckets = [];

        foreach ($rows as $row) {
            $headerId = (int) $row->header_id;
            $globalSamples[$headerId] = true;

            $swClass = $this->classifyResultValue($row->software_result);
            $visClass = $this->classifyResultValue($row->visual_result);

            $isPositive = ($swClass === 'positive' || $visClass === 'positive');
            $isAbnormal = !$isPositive && ($swClass === 'abnormal' || $visClass === 'abnormal');
            $isNegative = !$isPositive && !$isAbnormal && ($swClass === 'negative' || $visClass === 'negative');

            if ($swClass !== 'empty' && $visClass !== 'empty') {
                $swVisComparable++;
                if ($swClass === $visClass) {
                    $swVisAgreed++;
                }
            }

            $totalDrugTests++;
            if ($isPositive) {
                $totalPositive++;
                $globalPositiveSamples[$headerId] = true;
            } elseif ($isAbnormal) {
                $totalAbnormal++;
            } elseif ($isNegative) {
                $totalNegative++;
            }

            // Identify drug key and snapshot metadata directly from PatientTests
            $normalizedSubstance = strtoupper(trim((string) ($row->substance ?? '')));
            if ($normalizedSubstance === '') {
                $normalizedSubstance = 'UNKNOWN';
            }

            $snapshotName = $row->drug_name !== null && trim((string) $row->drug_name) !== ''
                ? trim((string) $row->drug_name)
                : null;
            $hasDrug = $snapshotName !== null;
            $drugKey = 'code:' . $normalizedSubstance;
            $drugCode = $normalizedSubstance;
            $drugName = $snapshotName;
            $cutOff = $row->drug_cut_off !== null ? (int) $row->drug_cut_off : null;

            // Identify location bucket
            if ($row->location_id !== null) {
                $locKey = 'loc:' . (int) $row->location_id;
                if (!isset($locationBuckets[$locKey])) {
                    $locationBuckets[$locKey] = $this->initLocationBucket(
                        (int) $row->location_id,
                        (string) $row->location_name,
                        (string) ($row->location_code ?? ''),
                        false
                    );
                }
            } else {
                $locKey = 'unassigned';
                if (!isset($locationBuckets[$locKey])) {
                    $locationBuckets[$locKey] = $this->initLocationBucket(
                        null,
                        'Unassigned Location',
                        'UNASSIGNED',
                        true
                    );
                }
            }

            // Update global drug accumulator
            if (!isset($globalDrugs[$drugKey])) {
                $globalDrugs[$drugKey] = $this->initDrugBucket($drugKey, $drugCode, $drugName, $cutOff, $hasDrug);
            } else {
                if ($globalDrugs[$drugKey]['drugName'] === null && $drugName !== null) {
                    $globalDrugs[$drugKey]['drugName'] = $drugName;
                    $globalDrugs[$drugKey]['isMapped'] = true;
                }
                if ($globalDrugs[$drugKey]['cutOff'] === null && $cutOff !== null) {
                    $globalDrugs[$drugKey]['cutOff'] = $cutOff;
                }
            }
            $this->accumulateDrugRow($globalDrugs[$drugKey], $isPositive, $isNegative, $isAbnormal, $swClass, $visClass);
            if ($isPositive) {
                $globalDrugs[$drugKey]['_locationsDetected'][$locKey] = true;
            }

            // Update location accumulator
            $locBucket = &$locationBuckets[$locKey];
            $locBucket['_samples'][$headerId] = true;
            $locBucket['totalDrugTests']++;
            if ($isPositive) {
                $locBucket['totalPositive']++;
                $locBucket['_positiveSamples'][$headerId] = true;
            } elseif ($isAbnormal) {
                $locBucket['totalAbnormal']++;
            } elseif ($isNegative) {
                $locBucket['totalNegative']++;
            }

            if (!isset($locBucket['_substances'][$drugKey])) {
                $locBucket['_substances'][$drugKey] = $this->initDrugBucket($drugKey, $drugCode, $drugName, $cutOff, $hasDrug);
            } else {
                if ($locBucket['_substances'][$drugKey]['drugName'] === null && $drugName !== null) {
                    $locBucket['_substances'][$drugKey]['drugName'] = $drugName;
                    $locBucket['_substances'][$drugKey]['isMapped'] = true;
                }
                if ($locBucket['_substances'][$drugKey]['cutOff'] === null && $cutOff !== null) {
                    $locBucket['_substances'][$drugKey]['cutOff'] = $cutOff;
                }
            }
            $this->accumulateDrugRow($locBucket['_substances'][$drugKey], $isPositive, $isNegative, $isAbnormal, $swClass, $visClass);
            unset($locBucket);

            // Update time series bucket
            $rawDate = $row->header_created_at ?? $row->device_datetime;
            $dateKey = null;
            if ($rawDate !== null && $rawDate !== '') {
                try {
                    $dateKey = Carbon::make($rawDate)?->format('Y-m-d');
                } catch (\Throwable) {
                    $dateKey = null;
                }
            }

            if ($dateKey !== null) {
                if (!isset($timeSeriesBuckets[$dateKey])) {
                    $timeSeriesBuckets[$dateKey] = [
                        'date' => $dateKey,
                        'label' => Carbon::createFromFormat('Y-m-d', $dateKey)->format('M d'),
                        'totalTested' => 0,
                        'positiveCount' => 0,
                        'negativeCount' => 0,
                        'abnormalCount' => 0,
                        '_byDrug' => [],
                    ];
                }

                $timeSeriesBuckets[$dateKey]['totalTested']++;
                if ($isPositive) {
                    $timeSeriesBuckets[$dateKey]['positiveCount']++;
                    $timeSeriesBuckets[$dateKey]['_byDrug'][$drugCode] = ($timeSeriesBuckets[$dateKey]['_byDrug'][$drugCode] ?? 0) + 1;
                } elseif ($isAbnormal) {
                    $timeSeriesBuckets[$dateKey]['abnormalCount']++;
                } elseif ($isNegative) {
                    $timeSeriesBuckets[$dateKey]['negativeCount']++;
                }
            }
        }

        // 4. Finalize & sort allLocations drug ranking
        $allLocations = $this->finalizeDrugList($globalDrugs, $totalPositive, true);

        // 5. Finalize & sort per-location breakdown
        $byLocation = [];
        $locationsWithTests = 0;

        foreach ($locationBuckets as $locKey => $bucket) {
            $samplesCount = count($bucket['_samples']);
            $positiveSamplesCount = count($bucket['_positiveSamples']);
            if ($bucket['totalDrugTests'] > 0) {
                $locationsWithTests++;
            }

            $substances = $this->finalizeDrugList($bucket['_substances'], $bucket['totalPositive'], false);
            $topSubstance = ($substances !== [] && $substances[0]['positiveCount'] > 0)
                ? [
                    'drugKey' => $substances[0]['drugKey'],
                    'drugCode' => $substances[0]['drugCode'],
                    'drugName' => $substances[0]['drugName'],
                    'cutOff' => $substances[0]['cutOff'],
                    'positiveCount' => $substances[0]['positiveCount'],
                    'totalTested' => $substances[0]['totalTested'],
                    'positiveRate' => $substances[0]['positiveRate'],
                ]
                : null;

            $byLocation[] = [
                'locationKey' => $locKey,
                'locationId' => $bucket['locationId'],
                'locationName' => $bucket['locationName'],
                'locationCode' => $bucket['locationCode'],
                'isUnassigned' => $bucket['isUnassigned'],
                'samplesCount' => $samplesCount,
                'positiveSamplesCount' => $positiveSamplesCount,
                'totalDrugTests' => $bucket['totalDrugTests'],
                'totalPositive' => $bucket['totalPositive'],
                'totalNegative' => $bucket['totalNegative'],
                'totalAbnormal' => $bucket['totalAbnormal'],
                'positivityRate' => $this->rate($bucket['totalPositive'], $bucket['totalDrugTests']),
                'mostConsumed' => $topSubstance,
                'substances' => $substances,
            ];
        }

        usort($byLocation, static function (array $a, array $b): int {
            if ($a['totalPositive'] !== $b['totalPositive']) {
                return $b['totalPositive'] <=> $a['totalPositive'];
            }
            if ($a['positivityRate'] !== $b['positivityRate']) {
                return $b['positivityRate'] <=> $a['positivityRate'];
            }
            if ($a['totalDrugTests'] !== $b['totalDrugTests']) {
                return $b['totalDrugTests'] <=> $a['totalDrugTests'];
            }
            if ($a['isUnassigned'] !== $b['isUnassigned']) {
                return $a['isUnassigned'] ? 1 : -1;
            }

            return strcasecmp($a['locationName'], $b['locationName']);
        });

        // 6. Build top-5 drug trend series metadata & timeSeries array
        $topDrugSeries = [];
        $trendCandidates = array_values(array_filter($allLocations, static fn (array $d): bool => $d['positiveCount'] > 0));
        if ($trendCandidates === []) {
            $trendCandidates = array_slice($allLocations, 0, 5);
        } else {
            $trendCandidates = array_slice($trendCandidates, 0, 5);
        }

        foreach ($trendCandidates as $idx => $drug) {
            $topDrugSeries[] = [
                'drugCode' => $drug['drugCode'],
                'drugName' => $drug['drugName'],
                'color' => self::TOP_TREND_PALETTE[$idx % count(self::TOP_TREND_PALETTE)],
            ];
        }

        ksort($timeSeriesBuckets);
        $timeSeries = [];
        foreach ($timeSeriesBuckets as $bucket) {
            $topDrugsMap = [];
            foreach ($topDrugSeries as $series) {
                $code = $series['drugCode'];
                $topDrugsMap[$code] = (int) ($bucket['_byDrug'][$code] ?? 0);
            }

            $timeSeries[] = [
                'date' => $bucket['date'],
                'label' => $bucket['label'],
                'totalTested' => $bucket['totalTested'],
                'positiveCount' => $bucket['positiveCount'],
                'negativeCount' => $bucket['negativeCount'],
                'abnormalCount' => $bucket['abnormalCount'],
                'positivityRate' => $this->rate($bucket['positiveCount'], $bucket['totalTested']),
                'topDrugs' => $topDrugsMap,
            ];
        }

        // 7. Build Location × Substance Heatmap Matrix
        $heatmapDrugs = array_map(static fn (array $d): array => [
            'drugKey' => $d['drugKey'],
            'drugCode' => $d['drugCode'],
            'drugName' => $d['drugName'],
            'cutOff' => $d['cutOff'],
            'positiveCount' => $d['positiveCount'],
        ], $allLocations);

        $heatmapRows = [];
        $maxCellPositive = 0;

        foreach ($byLocation as $loc) {
            $substanceByKey = [];
            foreach ($loc['substances'] as $sub) {
                $substanceByKey[$sub['drugKey']] = $sub;
            }
            $topDrugKey = $loc['mostConsumed']['drugKey'] ?? null;

            $cells = [];
            foreach ($heatmapDrugs as $hDrug) {
                $key = $hDrug['drugKey'];
                $sub = $substanceByKey[$key] ?? null;
                $pos = $sub ? (int) $sub['positiveCount'] : 0;
                if ($pos > $maxCellPositive) {
                    $maxCellPositive = $pos;
                }

                $cells[$key] = [
                    'positiveCount' => $pos,
                    'totalTested' => $sub ? (int) $sub['totalTested'] : 0,
                    'positiveRate' => $sub ? (float) $sub['positiveRate'] : 0.0,
                    'isLocationTop' => $topDrugKey !== null && $topDrugKey === $key && $pos > 0,
                ];
            }

            $heatmapRows[] = [
                'locationKey' => $loc['locationKey'],
                'locationId' => $loc['locationId'],
                'locationName' => $loc['locationName'],
                'locationCode' => $loc['locationCode'],
                'isUnassigned' => $loc['isUnassigned'],
                'totalPositive' => $loc['totalPositive'],
                'totalDrugTests' => $loc['totalDrugTests'],
                'cells' => $cells,
            ];
        }

        // 8. Executive KPIs
        $mostConsumedOverall = ($allLocations !== [] && $allLocations[0]['positiveCount'] > 0)
            ? [
                'drugCode' => $allLocations[0]['drugCode'],
                'drugName' => $allLocations[0]['drugName'],
                'cutOff' => $allLocations[0]['cutOff'],
                'positiveCount' => $allLocations[0]['positiveCount'],
                'totalTested' => $allLocations[0]['totalTested'],
                'positiveRate' => $allLocations[0]['positiveRate'],
            ]
            : null;

        $topLocationByPositives = ($byLocation !== [] && $byLocation[0]['totalPositive'] > 0)
            ? [
                'locationKey' => $byLocation[0]['locationKey'],
                'locationId' => $byLocation[0]['locationId'],
                'locationName' => $byLocation[0]['locationName'],
                'positiveCount' => $byLocation[0]['totalPositive'],
                'positivityRate' => $byLocation[0]['positivityRate'],
                'mostConsumedCode' => $byLocation[0]['mostConsumed']['drugCode'] ?? null,
                'mostConsumedName' => $byLocation[0]['mostConsumed']['drugName'] ?? null,
            ]
            : null;

        $totalSamples = count($globalSamples);

        return [
            'kpis' => [
                'totalSamples' => $totalSamples,
                'positiveSamplesCount' => count($globalPositiveSamples),
                'totalDrugTests' => $totalDrugTests,
                'avgDrugsPerSample' => $totalSamples > 0 ? round($totalDrugTests / $totalSamples, 1) : 0.0,
                'totalPositive' => $totalPositive,
                'totalNegative' => $totalNegative,
                'totalAbnormal' => $totalAbnormal,
                'overallPositivityRate' => $this->rate($totalPositive, $totalDrugTests),
                'negativeRate' => $this->rate($totalNegative, $totalDrugTests),
                'abnormalRate' => $this->rate($totalAbnormal, $totalDrugTests),
                'softwareVisualAgreementRate' => $swVisComparable > 0
                    ? round(($swVisAgreed / $swVisComparable) * 100, 1)
                    : null,
                'locationsWithTests' => $locationsWithTests,
                'totalLocations' => count($byLocation),
                'mostConsumedOverall' => $mostConsumedOverall,
                'topLocationByPositives' => $topLocationByPositives,
            ],
            'allLocations' => $allLocations,
            'byLocation' => $byLocation,
            'timeSeries' => $timeSeries,
            'topDrugSeries' => $topDrugSeries,
            'heatmap' => [
                'drugs' => $heatmapDrugs,
                'locations' => $heatmapRows,
                'maxPositive' => $maxCellPositive,
            ],
            'appliedFilters' => [
                'locationId' => $locationFilter !== null && $locationFilter !== '' ? (string) $locationFilter : null,
                'dateFrom' => $dateFrom,
                'dateTo' => $dateTo,
                'statusScope' => $statusScope,
                'drugCode' => $drugCodeFilter,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function initLocationBucket(?int $locationId, string $name, string $code, bool $isUnassigned): array
    {
        return [
            'locationId' => $locationId,
            'locationName' => $name,
            'locationCode' => $code,
            'isUnassigned' => $isUnassigned,
            'totalDrugTests' => 0,
            'totalPositive' => 0,
            'totalNegative' => 0,
            'totalAbnormal' => 0,
            '_samples' => [],
            '_positiveSamples' => [],
            '_substances' => [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function initDrugBucket(
        string $drugKey,
        string $drugCode,
        ?string $drugName,
        ?int $cutOff,
        bool $isMapped
    ): array {
        return [
            'drugKey' => $drugKey,
            'drugCode' => $drugCode,
            'drugName' => $drugName,
            'cutOff' => $cutOff,
            'isMapped' => $isMapped,
            'totalTested' => 0,
            'positiveCount' => 0,
            'negativeCount' => 0,
            'abnormalCount' => 0,
            'softwarePositiveCount' => 0,
            'visualPositiveCount' => 0,
            '_locationsDetected' => [],
        ];
    }

    /**
     * @param array<string, mixed> $bucket
     */
    private function accumulateDrugRow(
        array &$bucket,
        bool $isPositive,
        bool $isNegative,
        bool $isAbnormal,
        string $swClass,
        string $visClass
    ): void {
        $bucket['totalTested']++;

        if ($isPositive) {
            $bucket['positiveCount']++;
        } elseif ($isAbnormal) {
            $bucket['abnormalCount']++;
        } elseif ($isNegative) {
            $bucket['negativeCount']++;
        }

        if ($swClass === 'positive') {
            $bucket['softwarePositiveCount']++;
        }
        if ($visClass === 'positive') {
            $bucket['visualPositiveCount']++;
        }
    }

    /**
     * @param array<string, array<string, mixed>> $buckets
     * @return array<int, array<string, mixed>>
     */
    private function finalizeDrugList(array $buckets, int $scopeTotalPositive, bool $includeLocationSpread): array
    {
        $items = [];
        foreach ($buckets as $bucket) {
            $positiveRate = $this->rate($bucket['positiveCount'], $bucket['totalTested']);
            $shareOfPositives = $scopeTotalPositive > 0
                ? round(($bucket['positiveCount'] / $scopeTotalPositive) * 100, 1)
                : 0.0;

            $item = [
                'rank' => 0,
                'drugKey' => $bucket['drugKey'],
                'drugCode' => $bucket['drugCode'],
                'drugName' => $bucket['drugName'],
                'cutOff' => $bucket['cutOff'],
                'isMapped' => $bucket['isMapped'],
                'totalTested' => $bucket['totalTested'],
                'positiveCount' => $bucket['positiveCount'],
                'negativeCount' => $bucket['negativeCount'],
                'abnormalCount' => $bucket['abnormalCount'],
                'softwarePositiveCount' => $bucket['softwarePositiveCount'],
                'visualPositiveCount' => $bucket['visualPositiveCount'],
                'positiveRate' => $positiveRate,
                'shareOfPositives' => $shareOfPositives,
            ];

            if ($includeLocationSpread) {
                $item['locationsDetectedCount'] = count($bucket['_locationsDetected']);
            }

            $items[] = $item;
        }

        usort($items, static function (array $a, array $b): int {
            if ($a['positiveCount'] !== $b['positiveCount']) {
                return $b['positiveCount'] <=> $a['positiveCount'];
            }
            if ($a['positiveRate'] !== $b['positiveRate']) {
                return $b['positiveRate'] <=> $a['positiveRate'];
            }
            if ($a['totalTested'] !== $b['totalTested']) {
                return $b['totalTested'] <=> $a['totalTested'];
            }

            $nameA = $a['drugName'] ?? $a['drugCode'];
            $nameB = $b['drugName'] ?? $b['drugCode'];

            return strcasecmp($nameA, $nameB);
        });

        foreach ($items as $idx => &$item) {
            $item['rank'] = $idx + 1;
        }
        unset($item);

        return $items;
    }

    private function rate(int $numerator, int $denominator): float
    {
        if ($denominator <= 0) {
            return 0.0;
        }

        return round(($numerator / $denominator) * 100, 2);
    }
}
