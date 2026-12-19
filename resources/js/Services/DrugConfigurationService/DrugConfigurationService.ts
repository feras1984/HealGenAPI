import { Service } from 'typedi';
import axios from 'axios';
import {
    DrugConfiguration,
    DrugConfigurationPayload,
} from '@/models/drug/DrugConfiguration';

export interface DrugConfigurationListResponse {
    status: boolean;
    data: DrugConfiguration[];
}

export interface DrugConfigurationMutationResponse {
    status: boolean;
    message: string;
    drug?: DrugConfiguration;
}

@Service()
class DrugConfigurationService {
    fetchAll = () => {
        return axios.get<DrugConfigurationListResponse>('/drug-configuration/data');
    };

    create = (payload: DrugConfigurationPayload) => {
        return axios.post<DrugConfigurationMutationResponse>('/drug-configuration', payload);
    };

    update = (id: number, payload: DrugConfigurationPayload) => {
        return axios.patch<DrugConfigurationMutationResponse>(`/drug-configuration/${id}`, payload);
    };

    remove = (id: number) => {
        return axios.delete<DrugConfigurationMutationResponse>(`/drug-configuration/${id}`);
    };

    validateCode = (code: string, id?: number) => {
        return axios.post<{ status: boolean }>(
            `/drug-configuration/validate/code/${id || -1}`,
            { code }
        );
    };
}

export default DrugConfigurationService;
