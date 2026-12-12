export interface DrugOption {
    id: number;
    name: string;
    code: string;
    cutOff: number;
}

export interface MostConsumedSpotlight {
    drugKey?: string;
    drugId: number | null;
    drugCode: string;
    drugName: string | null;
    cutOff: number | null;
    positiveCount: number;
    totalTested: number;
    positiveRate: number;
}

export interface TopLocationSpotlight {
    locationKey: string;
    locationId: number | null;
    locationName: string;
    positiveCount: number;
    positivityRate: number;
    mostConsumedCode: string | null;
    mostConsumedName: string | null;
}

export interface DrugStatisticsKpis {
    totalSamples: number;
    positiveSamplesCount: number;
    totalDrugTests: number;
    avgDrugsPerSample: number;
    totalPositive: number;
    totalNegative: number;
    totalAbnormal: number;
    overallPositivityRate: number;
    negativeRate: number;
    abnormalRate: number;
    softwareVisualAgreementRate: number | null;
    locationsWithTests: number;
    totalLocations: number;
    mostConsumedOverall: MostConsumedSpotlight | null;
    topLocationByPositives: TopLocationSpotlight | null;
}

export interface DrugStatRow {
    rank: number;
    drugKey: string;
    drugId: number | null;
    drugCode: string;
    drugName: string | null;
    cutOff: number | null;
    isMapped: boolean;
    totalTested: number;
    positiveCount: number;
    negativeCount: number;
    abnormalCount: number;
    softwarePositiveCount: number;
    visualPositiveCount: number;
    positiveRate: number;
    shareOfPositives: number;
    locationsDetectedCount?: number;
}

export interface LocationDrugStats {
    locationKey: string;
    locationId: number | null;
    locationName: string;
    locationCode: string;
    isUnassigned: boolean;
    samplesCount: number;
    positiveSamplesCount: number;
    totalDrugTests: number;
    totalPositive: number;
    totalNegative: number;
    totalAbnormal: number;
    positivityRate: number;
    mostConsumed: MostConsumedSpotlight | null;
    substances: DrugStatRow[];
}

export interface DrugTimeSeriesPoint {
    date: string;
    label: string;
    totalTested: number;
    positiveCount: number;
    negativeCount: number;
    abnormalCount: number;
    positivityRate: number;
    topDrugs: Record<string, number>;
}

export interface TopDrugSeriesMeta {
    drugCode: string;
    drugName: string | null;
    color: string;
}

export interface HeatmapDrugColumn {
    drugKey: string;
    drugCode: string;
    drugName: string | null;
    cutOff: number | null;
    positiveCount: number;
}

export interface HeatmapCell {
    positiveCount: number;
    totalTested: number;
    positiveRate: number;
    isLocationTop: boolean;
}

export interface HeatmapLocationRow {
    locationKey: string;
    locationId: number | null;
    locationName: string;
    locationCode: string;
    isUnassigned: boolean;
    totalPositive: number;
    totalDrugTests: number;
    cells: Record<string, HeatmapCell>;
}

export interface DrugHeatmapData {
    drugs: HeatmapDrugColumn[];
    locations: HeatmapLocationRow[];
    maxPositive: number;
}

export interface DrugStatisticsFilters {
    locationId?: string | number | null;
    dateFrom?: string | null;
    dateTo?: string | null;
    statusScope?: 'all' | 'confirmed' | 'pending';
    drugId?: string | number | null;
}

export interface DrugStatisticsPayload {
    kpis: DrugStatisticsKpis;
    allLocations: DrugStatRow[];
    byLocation: LocationDrugStats[];
    timeSeries: DrugTimeSeriesPoint[];
    topDrugSeries: TopDrugSeriesMeta[];
    heatmap: DrugHeatmapData;
    appliedFilters: {
        locationId: string | null;
        dateFrom: string | null;
        dateTo: string | null;
        statusScope: 'all' | 'confirmed' | 'pending';
        drugId: number | null;
    };
}
