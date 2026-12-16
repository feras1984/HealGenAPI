import React, { useCallback, useState } from 'react';
import {
    Box,
    Button,
    Card,
    CardContent,
    Chip,
    FormControl,
    InputLabel,
    LinearProgress,
    MenuItem,
    Paper,
    Select,
    Tab,
    Tabs,
    TextField,
    Typography,
} from '@mui/material';
import RefreshIcon from '@mui/icons-material/Refresh';
import FilterAltOffIcon from '@mui/icons-material/FilterAltOff';
import ScienceIcon from '@mui/icons-material/Science';
import WarningAmberIcon from '@mui/icons-material/WarningAmber';
import PercentIcon from '@mui/icons-material/Percent';
import EmojiEventsIcon from '@mui/icons-material/EmojiEvents';
import LocationOnIcon from '@mui/icons-material/LocationOn';
import VerifiedIcon from '@mui/icons-material/Verified';
import PublicIcon from '@mui/icons-material/Public';
import DomainIcon from '@mui/icons-material/Domain';
import { useTranslation } from 'react-i18next';
import { useAppSelector } from '@/Redux/Store/hook';
import useSnackbarHook from '@/Hooks/SnackbarHook';
import CustomSnackbar from '@/Components/Snackbar/CustomSnackbar';
import Location from '@/models/location/Location';
import {
    DrugOption,
    DrugStatisticsFilters,
    DrugStatisticsPayload,
} from '@/models/drugStatistics/DrugStatisticsData';
import { fetchDrugStatistics } from '@/Services/DrugStatisticsService/DrugStatisticsService';
import AllLocationsDrugStatsView from './AllLocationsDrugStatsView';
import ByLocationDrugStatsView from './ByLocationDrugStatsView';

interface DrugStatisticsContainerProps {
    initialData: DrugStatisticsPayload;
    locations: Location[];
    drugs: DrugOption[];
    initialFilters?: DrugStatisticsFilters;
}

const DrugStatisticsContainer: React.FC<DrugStatisticsContainerProps> = ({
    initialData,
    locations,
    drugs,
    initialFilters = {},
}) => {
    const [data, setData] = useState<DrugStatisticsPayload>(initialData);
    const [filters, setFilters] = useState<DrugStatisticsFilters>({
        locationId: initialFilters.locationId ?? '',
        dateFrom: initialFilters.dateFrom ?? '',
        dateTo: initialFilters.dateTo ?? '',
        statusScope: initialFilters.statusScope ?? 'all',
        drugCode: initialFilters.drugCode ?? '',
    });
    const [loading, setLoading] = useState<boolean>(false);
    const [activeTab, setActiveTab] = useState<'all' | 'location'>('all');
    const [selectedLocationKey, setSelectedLocationKey] = useState<string | null>(
        initialData.byLocation[0]?.locationKey ?? null
    );

    const dark = useAppSelector((state) => state.theme.dark);
    const direction = useAppSelector((state) => state.languages.direction);
    const currentLang = useAppSelector((state) => state.languages.language);
    const { t, i18n } = useTranslation();
    const isRtl = direction === 'rtl' || currentLang === 'ar' || i18n.language === 'ar';
    const { snackbar, setSnackbar, handleClose } = useSnackbarHook({
        open: false,
        message: '',
        severity: 'info',
    });

    const loadStatistics = useCallback(
        (nextFilters: DrugStatisticsFilters) => {
            setLoading(true);
            fetchDrugStatistics(nextFilters)
                .then((res) => {
                    if (res.data?.data) {
                        const nextData = res.data.data;
                        setData(nextData);
                        setSelectedLocationKey((prev) => {
                            if (prev && nextData.byLocation.some((l) => l.locationKey === prev)) {
                                return prev;
                            }
                            return nextData.byLocation[0]?.locationKey ?? null;
                        });
                    }
                })
                .catch(() => {
                    setSnackbar({
                        open: true,
                        message: t('drugStats.loadFailed') || 'Failed to refresh drug statistics.',
                        severity: 'error',
                    });
                })
                .finally(() => {
                    setLoading(false);
                });
        },
        [setSnackbar, t]
    );

    const updateFilter = (key: keyof DrugStatisticsFilters, value: string | number) => {
        const next: DrugStatisticsFilters = { ...filters, [key]: value };
        setFilters(next);
        loadStatistics(next);
    };

    const resetFilters = () => {
        const cleared: DrugStatisticsFilters = {
            locationId: '',
            dateFrom: '',
            dateTo: '',
            statusScope: 'all',
            drugCode: '',
        };
        setFilters(cleared);
        loadStatistics(cleared);
    };

    const handleDrillIntoLocation = (locationKey: string) => {
        setSelectedLocationKey(locationKey);
        setActiveTab('location');
    };

    const { kpis } = data;
    const cardBg = dark ? 'var(--clr-bg-content-dark, #1e293b)' : '#ffffff';
    const cardBorder = dark ? 'rgba(255,255,255,0.1)' : 'rgba(0,0,0,0.08)';

    return (
        <Box sx={{ p: { xs: 2, md: 3 }, direction: isRtl ? 'rtl' : 'ltr' }}>
            {/* Page Header */}
            <Box
                sx={{
                    display: 'flex',
                    justifyContent: 'space-between',
                    alignItems: { xs: 'flex-start', sm: 'center' },
                    flexDirection: { xs: 'column', sm: 'row' },
                    gap: 2,
                    mb: 3,
                }}
            >
                <Box>
                    <Typography variant="h4" color="text.primary" sx={{ fontWeight: 800 }}>
                        {t('drugStats.pageTitle') || 'Drug Consumption & Results Statistics'}
                    </Typography>
                    <Typography variant="body2" color="text.secondary" sx={{ mt: 0.5 }}>
                        {t('drugStats.pageSubtitle') ||
                            'Detailed toxicology analytics across all locations and per location, ranked by most consumed substances.'}
                    </Typography>
                </Box>

                <Box sx={{ display: 'flex', gap: 1 }}>
                    <Button
                        variant="outlined"
                        size="small"
                        startIcon={<FilterAltOffIcon />}
                        onClick={resetFilters}
                        disabled={loading}
                    >
                        {t('drugStats.resetFilters') || 'Reset'}
                    </Button>
                    <Button
                        variant="contained"
                        size="small"
                        startIcon={<RefreshIcon />}
                        onClick={() => loadStatistics(filters)}
                        disabled={loading}
                    >
                        {t('drugStats.refresh') || 'Refresh'}
                    </Button>
                </Box>
            </Box>

            {/* Filter Toolbar */}
            <Paper
                variant="outlined"
                sx={{
                    p: 2,
                    mb: 3,
                    borderRadius: 2,
                    backgroundColor: cardBg,
                    borderColor: cardBorder,
                }}
            >
                <Box
                    sx={{
                        display: 'grid',
                        gridTemplateColumns: {
                            xs: '1fr',
                            sm: 'repeat(2, 1fr)',
                            lg: 'repeat(5, 1fr)',
                        },
                        gap: 2,
                    }}
                >
                    <FormControl size="small" fullWidth>
                        <InputLabel>{t('drugStats.filterLocation') || 'Location'}</InputLabel>
                        <Select
                            label={t('drugStats.filterLocation') || 'Location'}
                            value={filters.locationId ?? ''}
                            onChange={(e) => updateFilter('locationId', e.target.value)}
                        >
                            <MenuItem value="">{t('drugStats.allLocationsOption') || 'All Locations'}</MenuItem>
                            {locations.map((loc) => (
                                <MenuItem key={loc.id} value={String(loc.id)}>
                                    {loc.name}
                                </MenuItem>
                            ))}
                            <MenuItem value="unassigned">
                                {t('drugStats.unassignedLocation') || 'Unassigned Location'}
                            </MenuItem>
                        </Select>
                    </FormControl>

                    <FormControl size="small" fullWidth>
                        <InputLabel>{t('drugStats.filterStatusScope') || 'Sample Scope'}</InputLabel>
                        <Select
                            label={t('drugStats.filterStatusScope') || 'Sample Scope'}
                            value={filters.statusScope ?? 'all'}
                            onChange={(e) => updateFilter('statusScope', e.target.value)}
                        >
                            <MenuItem value="all">{t('drugStats.statusAll') || 'All Tests'}</MenuItem>
                            <MenuItem value="confirmed">
                                {t('drugStats.statusConfirmed') || 'Confirmed Only (Confirmed / SentToHIS)'}
                            </MenuItem>
                            <MenuItem value="pending">{t('drugStats.statusPending') || 'Pending Review'}</MenuItem>
                        </Select>
                    </FormControl>

                    <FormControl size="small" fullWidth>
                        <InputLabel>{t('drugStats.filterDrug') || 'Substance'}</InputLabel>
                        <Select
                            label={t('drugStats.filterDrug') || 'Substance'}
                            value={filters.drugCode ?? ''}
                            onChange={(e) => updateFilter('drugCode', e.target.value)}
                        >
                            <MenuItem value="">{t('drugStats.allDrugsOption') || 'All Substances'}</MenuItem>
                            {drugs.map((drug) => (
                                <MenuItem key={drug.id} value={drug.code}>
                                    {drug.code} — {drug.name}
                                </MenuItem>
                            ))}
                        </Select>
                    </FormControl>

                    <TextField
                        size="small"
                        type="date"
                        label={t('drugStats.dateFrom') || 'From Date'}
                        value={filters.dateFrom ?? ''}
                        onChange={(e) => updateFilter('dateFrom', e.target.value)}
                        InputLabelProps={{ shrink: true }}
                        fullWidth
                    />

                    <TextField
                        size="small"
                        type="date"
                        label={t('drugStats.dateTo') || 'To Date'}
                        value={filters.dateTo ?? ''}
                        onChange={(e) => updateFilter('dateTo', e.target.value)}
                        InputLabelProps={{ shrink: true }}
                        fullWidth
                    />
                </Box>
            </Paper>

            {/* 6 Executive KPI Cards */}
            <Box
                sx={{
                    display: 'grid',
                    gridTemplateColumns: {
                        xs: '1fr',
                        sm: 'repeat(2, 1fr)',
                        lg: 'repeat(3, 1fr)',
                    },
                    gap: 2,
                    mb: 3,
                }}
            >
                {/* KPI 1: Samples & Drug Screens */}
                <Card variant="outlined" sx={{ borderRadius: 2, backgroundColor: cardBg, borderColor: cardBorder }}>
                    <CardContent sx={{ p: 2.25 }}>
                        <Box sx={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', mb: 1 }}>
                            <Typography variant="caption" color="text.secondary" sx={{ fontWeight: 700, textTransform: 'uppercase' }}>
                                {t('drugStats.kpiTotalSamples') || 'Samples & Drug Screens'}
                            </Typography>
                            <ScienceIcon sx={{ color: '#0ea5e9' }} fontSize="small" />
                        </Box>
                        <Typography variant="h4" sx={{ fontWeight: 800, color: 'text.primary' }}>
                            {kpis.totalSamples}{' '}
                            <Typography component="span" variant="h6" color="text.secondary" sx={{ fontWeight: 600 }}>
                                / {kpis.totalDrugTests}
                            </Typography>
                        </Typography>
                        <Typography variant="caption" color="text.secondary">
                            {t('drugStats.kpiAvgPerSample', { avg: kpis.avgDrugsPerSample }) ||
                                `Avg ${kpis.avgDrugsPerSample} drugs/sample`}
                        </Typography>
                    </CardContent>
                </Card>

                {/* KPI 2: Positive Detections */}
                <Card variant="outlined" sx={{ borderRadius: 2, backgroundColor: cardBg, borderColor: cardBorder }}>
                    <CardContent sx={{ p: 2.25 }}>
                        <Box sx={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', mb: 1 }}>
                            <Typography variant="caption" color="text.secondary" sx={{ fontWeight: 700, textTransform: 'uppercase' }}>
                                {t('drugStats.kpiPositiveDetections') || 'Positive Detections'}
                            </Typography>
                            <WarningAmberIcon sx={{ color: '#ef4444' }} fontSize="small" />
                        </Box>
                        <Typography variant="h4" sx={{ fontWeight: 800, color: kpis.totalPositive > 0 ? '#ef4444' : 'text.primary' }}>
                            {kpis.totalPositive}
                        </Typography>
                        <Typography variant="caption" color="text.secondary">
                            {t('drugStats.kpiPositiveSamples', { count: kpis.positiveSamplesCount }) ||
                                `${kpis.positiveSamplesCount} positive sample(s)`}
                        </Typography>
                    </CardContent>
                </Card>

                {/* KPI 3: Overall Positivity Rate */}
                <Card variant="outlined" sx={{ borderRadius: 2, backgroundColor: cardBg, borderColor: cardBorder }}>
                    <CardContent sx={{ p: 2.25 }}>
                        <Box sx={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', mb: 1 }}>
                            <Typography variant="caption" color="text.secondary" sx={{ fontWeight: 700, textTransform: 'uppercase' }}>
                                {t('drugStats.kpiOverallPositivity') || 'Overall Positivity Rate'}
                            </Typography>
                            <PercentIcon sx={{ color: '#f97316' }} fontSize="small" />
                        </Box>
                        <Typography variant="h4" sx={{ fontWeight: 800, color: 'text.primary', mb: 1 }}>
                            {kpis.overallPositivityRate.toFixed(2)}%
                        </Typography>
                        <LinearProgress
                            variant="determinate"
                            value={Math.min(100, kpis.overallPositivityRate)}
                            color={kpis.overallPositivityRate >= 15 ? 'error' : kpis.overallPositivityRate > 0 ? 'warning' : 'success'}
                            sx={{ height: 6, borderRadius: 3 }}
                        />
                    </CardContent>
                </Card>

                {/* KPI 4: #1 Most Consumed Substance */}
                <Card
                    variant="outlined"
                    sx={{
                        borderRadius: 2,
                        backgroundColor: kpis.mostConsumedOverall
                            ? dark
                                ? 'rgba(239, 68, 68, 0.12)'
                                : 'rgba(239, 68, 68, 0.04)'
                            : cardBg,
                        borderColor: kpis.mostConsumedOverall ? 'rgba(239, 68, 68, 0.35)' : cardBorder,
                    }}
                >
                    <CardContent sx={{ p: 2.25 }}>
                        <Box sx={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', mb: 1 }}>
                            <Typography variant="caption" color="text.secondary" sx={{ fontWeight: 700, textTransform: 'uppercase' }}>
                                {t('drugStats.kpiMostConsumed') || 'Most Consumed Substance'}
                            </Typography>
                            <EmojiEventsIcon sx={{ color: '#ef4444' }} fontSize="small" />
                        </Box>
                        {kpis.mostConsumedOverall ? (
                            <>
                                <Box sx={{ display: 'flex', alignItems: 'center', gap: 1, flexWrap: 'wrap' }}>
                                    <Typography variant="h6" sx={{ fontWeight: 800, color: 'text.primary' }}>
                                        {kpis.mostConsumedOverall.drugName || kpis.mostConsumedOverall.drugCode}
                                    </Typography>
                                    <Chip
                                        size="small"
                                        label={kpis.mostConsumedOverall.drugCode}
                                        color="error"
                                        sx={{ fontFamily: 'monospace', fontWeight: 700, height: 22 }}
                                    />
                                </Box>
                                <Typography variant="caption" color="text.secondary">
                                    <strong>{kpis.mostConsumedOverall.positiveCount}</strong> / {kpis.mostConsumedOverall.totalTested} ({kpis.mostConsumedOverall.positiveRate}%)
                                    {kpis.mostConsumedOverall.cutOff !== null ? ` • Cutoff ${kpis.mostConsumedOverall.cutOff} ng/mL` : ''}
                                </Typography>
                            </>
                        ) : (
                            <Typography variant="body1" color="text.secondary" sx={{ fontWeight: 600, mt: 0.5 }}>
                                {t('drugStats.kpiNoPositivesYet') || 'No positive detections'}
                            </Typography>
                        )}
                    </CardContent>
                </Card>

                {/* KPI 5: Top Positive Location */}
                <Card variant="outlined" sx={{ borderRadius: 2, backgroundColor: cardBg, borderColor: cardBorder }}>
                    <CardContent sx={{ p: 2.25 }}>
                        <Box sx={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', mb: 1 }}>
                            <Typography variant="caption" color="text.secondary" sx={{ fontWeight: 700, textTransform: 'uppercase' }}>
                                {t('drugStats.kpiTopLocation') || 'Top Positive Location'}
                            </Typography>
                            <LocationOnIcon sx={{ color: '#8b5cf6' }} fontSize="small" />
                        </Box>
                        {kpis.topLocationByPositives ? (
                            <>
                                <Typography variant="h6" sx={{ fontWeight: 800, color: 'text.primary' }} noWrap>
                                    {kpis.topLocationByPositives.locationName}
                                </Typography>
                                <Typography variant="caption" color="text.secondary">
                                    <strong>{kpis.topLocationByPositives.positiveCount}</strong> ({kpis.topLocationByPositives.positivityRate}%)
                                    {kpis.topLocationByPositives.mostConsumedCode
                                        ? ` • #1: ${kpis.topLocationByPositives.mostConsumedCode}`
                                        : ''}
                                </Typography>
                            </>
                        ) : (
                            <>
                                <Typography variant="body1" color="text.secondary" sx={{ fontWeight: 600, mt: 0.5 }}>
                                    {t('drugStats.kpiNoPositivesYet') || 'No positive detections'}
                                </Typography>
                                <Typography variant="caption" color="text.secondary">
                                    {kpis.locationsWithTests} / {kpis.totalLocations} {t('drugStats.colLocationsDetected') || 'Locations'}
                                </Typography>
                            </>
                        )}
                    </CardContent>
                </Card>

                {/* KPI 6: Negative / Invalid & Agreement */}
                <Card variant="outlined" sx={{ borderRadius: 2, backgroundColor: cardBg, borderColor: cardBorder }}>
                    <CardContent sx={{ p: 2.25 }}>
                        <Box sx={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', mb: 1 }}>
                            <Typography variant="caption" color="text.secondary" sx={{ fontWeight: 700, textTransform: 'uppercase' }}>
                                {t('drugStats.kpiNegativeInvalid') || 'Negative / Invalid'}
                            </Typography>
                            <VerifiedIcon sx={{ color: '#10b981' }} fontSize="small" />
                        </Box>
                        <Typography variant="h5" sx={{ fontWeight: 800, color: '#10b981' }}>
                            {kpis.totalNegative}{' '}
                            <Typography component="span" variant="body2" color="text.secondary">
                                ({kpis.negativeRate}%)
                            </Typography>
                            {' · '}
                            <Typography component="span" variant="h6" sx={{ color: '#f59e0b', fontWeight: 700 }}>
                                {kpis.totalAbnormal}
                            </Typography>
                        </Typography>
                        <Typography variant="caption" color="text.secondary">
                            {kpis.softwareVisualAgreementRate !== null
                                ? (t('drugStats.kpiAgreementRate', { rate: kpis.softwareVisualAgreementRate }) ||
                                    `SW/Visual agreement: ${kpis.softwareVisualAgreementRate}%`)
                                : `${kpis.abnormalRate}% invalid/abnormal`}
                        </Typography>
                    </CardContent>
                </Card>
            </Box>

            {/* Scope Switcher Tabs (All Locations vs By Location) */}
            <Paper
                variant="outlined"
                sx={{
                    mb: 3,
                    borderRadius: 2,
                    backgroundColor: cardBg,
                    borderColor: cardBorder,
                }}
            >
                <Tabs
                    value={activeTab}
                    onChange={(_, val) => setActiveTab(val)}
                    indicatorColor="primary"
                    textColor="primary"
                    variant="fullWidth"
                >
                    <Tab
                        value="all"
                        icon={<PublicIcon fontSize="small" />}
                        iconPosition="start"
                        label={t('drugStats.allLocationsTab') || 'All Locations Overview'}
                        sx={{ fontWeight: 700, textTransform: 'none', py: 1.5 }}
                    />
                    <Tab
                        value="location"
                        icon={<DomainIcon fontSize="small" />}
                        iconPosition="start"
                        label={`${t('drugStats.byLocationTab') || 'By Location Breakdown'} (${data.byLocation.length})`}
                        sx={{ fontWeight: 700, textTransform: 'none', py: 1.5 }}
                    />
                </Tabs>
            </Paper>

            {/* Active View */}
            {activeTab === 'all' ? (
                <AllLocationsDrugStatsView
                    data={data}
                    loading={loading}
                    dark={dark}
                    isRtl={isRtl}
                    onDrillIntoLocation={handleDrillIntoLocation}
                />
            ) : (
                <ByLocationDrugStatsView
                    locations={data.byLocation}
                    selectedLocationKey={selectedLocationKey}
                    onSelectLocationKey={setSelectedLocationKey}
                    loading={loading}
                    dark={dark}
                    isRtl={isRtl}
                />
            )}

            <CustomSnackbar
                open={snackbar.open}
                message={snackbar.message}
                onClose={handleClose}
                severity={snackbar.severity}
            />
        </Box>
    );
};

export default DrugStatisticsContainer;
