import React from 'react';
import { Head } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AdminLayout from '@/Layouts/Admin/AdminLayout';
import Location from '@/models/location/Location';
import {
    DrugOption,
    DrugStatisticsFilters,
    DrugStatisticsPayload,
} from '@/models/drugStatistics/DrugStatisticsData';
import DrugStatisticsContainer from '@/Services/DrugStatisticsService/Components/DrugStatisticsContainer';

interface DrugStatisticsPageProps {
    statistics: DrugStatisticsPayload;
    locations: Location[];
    drugs: DrugOption[];
    initialFilters?: DrugStatisticsFilters;
}

const DrugStatistics: React.FC<DrugStatisticsPageProps> = ({
    statistics,
    locations,
    drugs,
    initialFilters = {},
}) => {
    const { t } = useTranslation();

    return (
        <AdminLayout>
            <Head title={t('drugStats.pageTitle') || 'Drug Statistics'} />
            <DrugStatisticsContainer
                initialData={statistics}
                locations={locations}
                drugs={drugs}
                initialFilters={initialFilters}
            />
        </AdminLayout>
    );
};

export default DrugStatistics;
