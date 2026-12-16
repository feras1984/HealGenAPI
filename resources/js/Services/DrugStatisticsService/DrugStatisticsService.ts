import axios, { AxiosResponse } from 'axios';
import {
    DrugStatisticsFilters,
    DrugStatisticsPayload,
} from '@/models/drugStatistics/DrugStatisticsData';

export interface DrugStatisticsApiResponse {
    status: boolean;
    data: DrugStatisticsPayload;
}

export const fetchDrugStatistics = (
    filters: DrugStatisticsFilters = {}
): Promise<AxiosResponse<DrugStatisticsApiResponse>> => {
    const params: Record<string, string | number> = {};

    if (filters.locationId !== undefined && filters.locationId !== null && filters.locationId !== '') {
        params.locationId = filters.locationId;
    }
    if (filters.dateFrom) {
        params.dateFrom = filters.dateFrom;
    }
    if (filters.dateTo) {
        params.dateTo = filters.dateTo;
    }
    if (filters.statusScope) {
        params.statusScope = filters.statusScope;
    }
    if (filters.drugCode !== undefined && filters.drugCode !== null && filters.drugCode !== '') {
        params.drugCode = filters.drugCode;
    }

    return axios.get<DrugStatisticsApiResponse>('/drug-statistics/data', { params });
};
