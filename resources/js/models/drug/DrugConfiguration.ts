export interface DrugConfiguration {
    id: number;
    name: string;
    code: string;
    cutOff: number | null;
    createdAt?: string | null;
    updatedAt?: string | null;
}

export interface DrugConfigurationPayload {
    name: string;
    code: string;
    cut_off: number | null;
}
