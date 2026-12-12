import React, { useMemo, useState } from 'react';
import {
    Bar,
    BarChart,
    CartesianGrid,
    Cell,
    ComposedChart,
    Legend,
    Line,
    Pie,
    PieChart,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';
import {
    Box,
    Card,
    CardActionArea,
    CardContent,
    Chip,
    Divider,
    ToggleButton,
    ToggleButtonGroup,
    Typography,
} from '@mui/material';
import LocationOnIcon from '@mui/icons-material/LocationOn';
import EmojiEventsIcon from '@mui/icons-material/EmojiEvents';
import { useTranslation } from 'react-i18next';
import ChartCard from '@/Components/Charts/ChartCard';
import { LocationDrugStats } from '@/models/drugStatistics/DrugStatisticsData';
import RankedDrugStatsTable from './RankedDrugStatsTable';

interface ByLocationDrugStatsViewProps {
    locations: LocationDrugStats[];
    selectedLocationKey: string | null;
    onSelectLocationKey: (locationKey: string) => void;
    loading: boolean;
    dark: boolean;
    isRtl: boolean;
}

const ByLocationDrugStatsView: React.FC<ByLocationDrugStatsViewProps> = ({
    locations,
    selectedLocationKey,
    onSelectLocationKey,
    loading,
    dark,
    isRtl,
}) => {
    const { t } = useTranslation();

    const activeLocation = useMemo(() => {
        if (!locations.length) return null;
        if (selectedLocationKey) {
            const match = locations.find((l) => l.locationKey === selectedLocationKey);
            if (match) return match;
        }
        return locations[0];
    }, [locations, selectedLocationKey]);

    const [locRankMetric, setLocRankMetric] = useState<'positive' | 'rate' | 'tested'>(
        activeLocation && activeLocation.totalPositive > 0 ? 'positive' : 'tested'
    );

    const tooltipContentStyle = {
        backgroundColor: dark ? '#0f172a' : '#ffffff',
        border: `1px solid ${dark ? 'rgba(255,255,255,0.16)' : 'rgba(15,23,42,0.12)'}`,
        color: dark ? '#f8fafc' : '#0f172a',
        borderRadius: '8px',
        boxShadow: dark ? '0 8px 24px rgba(0,0,0,0.45)' : '0 4px 12px rgba(0,0,0,0.12)',
    };
    const tooltipItemStyle = {
        color: dark ? '#f1f5f9' : '#0f172a',
        fontWeight: 500,
    };
    const tooltipLabelStyle = {
        color: dark ? '#f8fafc' : '#0f172a',
        fontWeight: 700,
        marginBottom: 4,
    };
    const barHoverCursor = {
        fill: dark ? 'rgba(255, 255, 255, 0.06)' : 'rgba(15, 23, 42, 0.05)',
    };

    const resolveLocName = (loc: LocationDrugStats): string =>
        loc.isUnassigned ? (t('drugStats.unassignedLocation') || loc.locationName) : loc.locationName;

    // Chart 6: Location Comparison (Positive Bars + Tested Bars + Positivity Rate Line)
    const locationCompareData = useMemo(() => {
        return locations.map((loc) => ({
            locationKey: loc.locationKey,
            name: resolveLocName(loc),
            totalPositive: loc.totalPositive,
            totalDrugTests: loc.totalDrugTests,
            positivityRate: loc.positivityRate,
            mostConsumed: loc.mostConsumed
                ? `${loc.mostConsumed.drugCode} (${loc.mostConsumed.drugName || loc.mostConsumed.drugCode})`
                : (t('drugStats.noPositiveBadge') || '0 Positives'),
        }));
    }, [locations, t]);

    // Chart 7: Selected Location Horizontal Ranked Substances
    const activeLocRankingData = useMemo(() => {
        if (!activeLocation) return [];
        return activeLocation.substances.slice(0, 16).map((row) => ({
            shortLabel: row.drugCode,
            drugCode: row.drugCode,
            drugName: row.drugName || row.drugCode,
            cutOff: row.cutOff,
            positiveCount: row.positiveCount,
            positiveRate: row.positiveRate,
            totalTested: row.totalTested,
            value:
                locRankMetric === 'positive'
                    ? row.positiveCount
                    : locRankMetric === 'rate'
                        ? row.positiveRate
                        : row.totalTested,
        }));
    }, [activeLocation, locRankMetric]);

    // Chart 8a: Selected Location Outcome Donut
    const activeLocDonutData = useMemo(() => {
        if (!activeLocation) return [];
        return [
            { name: t('drugStats.colPositive') || 'Positive', value: activeLocation.totalPositive, color: '#ef4444' },
            { name: t('drugStats.colNegative') || 'Negative', value: activeLocation.totalNegative, color: '#10b981' },
            { name: t('drugStats.colAbnormal') || 'Invalid / Abnormal', value: activeLocation.totalAbnormal, color: '#f59e0b' },
        ].filter((d) => d.value > 0);
    }, [activeLocation, t]);

    // Chart 8b: Selected Location Software vs Visual Positives
    const swVsVisData = useMemo(() => {
        if (!activeLocation) return [];
        const withPositives = activeLocation.substances.filter(
            (s) => s.softwarePositiveCount > 0 || s.visualPositiveCount > 0
        );
        const target = withPositives.length > 0 ? withPositives.slice(0, 10) : activeLocation.substances.slice(0, 8);
        return target.map((row) => ({
            drugCode: row.drugCode,
            drugName: row.drugName || row.drugCode,
            softwarePositive: row.softwarePositiveCount,
            visualPositive: row.visualPositiveCount,
        }));
    }, [activeLocation]);

    const activeLocBarHeight = Math.max(300, activeLocRankingData.length * 26);

    return (
        <Box sx={{ display: 'flex', flexDirection: 'column', gap: 3 }}>
            {/* Chart 6: Location Comparison Composed Dual-Axis Chart */}
            <ChartCard
                title={t('drugStats.chartLocationCompareTitle') || 'Location Comparison: Positives vs. Positivity Rate'}
                subtitle={t('drugStats.chartLocationCompareSubtitle') || 'Positive detections volume overlaid with positivity rate %'}
                loading={loading}
                empty={locationCompareData.length === 0}
                height={330}
            >
                <Box sx={{ width: '100%', height: '100%', direction: 'ltr' }}>
                    <ResponsiveContainer width="100%" height="100%">
                        <ComposedChart data={locationCompareData} margin={{ top: 10, right: 24, left: 0, bottom: 20 }}>
                            <CartesianGrid strokeDasharray="3 3" stroke={dark ? '#334155' : '#e2e8f0'} />
                            <XAxis
                                dataKey="name"
                                stroke={dark ? '#94a3b8' : '#64748b'}
                                fontSize={11}
                                interval={0}
                                angle={-12}
                                textAnchor="end"
                            />
                            <YAxis yAxisId="left" stroke={dark ? '#94a3b8' : '#64748b'} fontSize={12} allowDecimals={false} />
                            <YAxis yAxisId="right" orientation="right" stroke="#f97316" fontSize={12} unit="%" />
                            <Tooltip
                                cursor={barHoverCursor}
                                contentStyle={tooltipContentStyle}
                                itemStyle={tooltipItemStyle}
                                labelStyle={tooltipLabelStyle}
                                formatter={(val: unknown, name: unknown) => [String(val), String(name)]}
                            />
                            <Legend verticalAlign="top" height={32} />
                            <Bar
                                yAxisId="left"
                                dataKey="totalDrugTests"
                                name={t('drugStats.colTested') || 'Tested'}
                                fill={dark ? 'rgba(56, 189, 248, 0.35)' : 'rgba(14, 165, 233, 0.25)'}
                                radius={[4, 4, 0, 0]}
                                maxBarSize={36}
                            />
                            <Bar
                                yAxisId="left"
                                dataKey="totalPositive"
                                name={t('drugStats.colPositive') || 'Positive'}
                                fill="#ef4444"
                                radius={[4, 4, 0, 0]}
                                maxBarSize={36}
                            />
                            <Line
                                yAxisId="right"
                                type="monotone"
                                dataKey="positivityRate"
                                name={t('drugStats.colPositiveRate') || 'Positivity Rate %'}
                                stroke="#f97316"
                                strokeWidth={2.5}
                                dot={{ r: 4 }}
                            />
                        </ComposedChart>
                    </ResponsiveContainer>
                </Box>
            </ChartCard>

            {/* Location Spotlight Leaderboard Cards */}
            <Box sx={{ direction: isRtl ? 'rtl' : 'ltr' }}>
                <Box sx={{ mb: 1.5 }}>
                    <Typography variant="h6" color="text.primary" sx={{ fontWeight: 700 }}>
                        {t('drugStats.locationLeaderboardTitle') || 'Locations Spotlight — Most Consumed Substance per Location'}
                    </Typography>
                    <Typography variant="body2" color="text.secondary">
                        {t('drugStats.locationLeaderboardHint') || 'Select a location card to inspect its charts and full ordered substance table below.'}
                    </Typography>
                </Box>

                <Box
                    sx={{
                        display: 'grid',
                        gridTemplateColumns: { xs: '1fr', sm: 'repeat(2, 1fr)', lg: 'repeat(3, 1fr)' },
                        gap: 2,
                    }}
                >
                    {locations.map((loc) => {
                        const isSelected = activeLocation?.locationKey === loc.locationKey;
                        const locName = resolveLocName(loc);
                        const top3 = loc.substances.slice(0, 3);

                        return (
                            <Card
                                key={loc.locationKey}
                                variant="outlined"
                                sx={{
                                    borderRadius: 2,
                                    borderWidth: isSelected ? 2 : 1,
                                    borderColor: isSelected
                                        ? 'primary.main'
                                        : dark
                                            ? 'rgba(255,255,255,0.1)'
                                            : 'rgba(0,0,0,0.08)',
                                    backgroundColor: dark ? 'var(--clr-bg-content-dark, #1e293b)' : '#ffffff',
                                    boxShadow: isSelected
                                        ? '0 4px 16px rgba(14, 165, 233, 0.2)'
                                        : 'none',
                                    transition: 'all 0.2s ease',
                                }}
                            >
                                <CardActionArea onClick={() => onSelectLocationKey(loc.locationKey)} sx={{ height: '100%' }}>
                                    <CardContent sx={{ p: 2.25 }}>
                                        <Box sx={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start', gap: 1, mb: 1.5 }}>
                                            <Box sx={{ display: 'flex', alignItems: 'center', gap: 1, minWidth: 0 }}>
                                                <LocationOnIcon color={isSelected ? 'primary' : 'action'} fontSize="small" />
                                                <Box sx={{ minWidth: 0 }}>
                                                    <Typography variant="subtitle1" sx={{ fontWeight: 700, lineHeight: 1.2 }} noWrap>
                                                        {locName}
                                                    </Typography>
                                                    <Typography variant="caption" color="text.secondary" sx={{ fontFamily: 'monospace' }}>
                                                        {loc.locationCode}
                                                    </Typography>
                                                </Box>
                                            </Box>
                                            <Chip
                                                size="small"
                                                label={`${loc.positivityRate.toFixed(1)}%`}
                                                color={loc.totalPositive > 0 ? 'error' : 'success'}
                                                variant={loc.totalPositive > 0 ? 'filled' : 'outlined'}
                                                sx={{ fontWeight: 700, height: 22 }}
                                            />
                                        </Box>

                                        {/* #1 Most Consumed Spotlight */}
                                        <Box
                                            sx={{
                                                p: 1.25,
                                                mb: 1.5,
                                                borderRadius: 1.5,
                                                backgroundColor: loc.mostConsumed
                                                    ? dark
                                                        ? 'rgba(239, 68, 68, 0.14)'
                                                        : 'rgba(239, 68, 68, 0.06)'
                                                    : dark
                                                        ? 'rgba(15, 23, 42, 0.45)'
                                                        : '#f8fafc',
                                                border: '1px solid',
                                                borderColor: loc.mostConsumed
                                                    ? 'rgba(239, 68, 68, 0.3)'
                                                    : dark
                                                        ? 'rgba(255,255,255,0.06)'
                                                        : 'rgba(0,0,0,0.05)',
                                            }}
                                        >
                                            <Box sx={{ display: 'flex', alignItems: 'center', gap: 0.75, mb: 0.5 }}>
                                                <EmojiEventsIcon
                                                    sx={{
                                                        fontSize: 16,
                                                        color: loc.mostConsumed ? '#ef4444' : 'text.disabled',
                                                    }}
                                                />
                                                <Typography variant="caption" color="text.secondary" sx={{ fontWeight: 600 }}>
                                                    {t('drugStats.kpiMostConsumed') || 'Most Consumed Substance'}
                                                </Typography>
                                            </Box>
                                            {loc.mostConsumed ? (
                                                <Box sx={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 1 }}>
                                                    <Typography variant="body2" sx={{ fontWeight: 700, color: 'text.primary' }} noWrap>
                                                        {loc.mostConsumed.drugName || loc.mostConsumed.drugCode}{' '}
                                                        <Typography component="span" variant="caption" sx={{ fontFamily: 'monospace', color: 'text.secondary' }}>
                                                            ({loc.mostConsumed.drugCode})
                                                        </Typography>
                                                    </Typography>
                                                    <Typography variant="caption" sx={{ fontWeight: 700, color: '#ef4444', whiteSpace: 'nowrap' }}>
                                                        {loc.mostConsumed.positiveCount} ({loc.mostConsumed.positiveRate}%)
                                                    </Typography>
                                                </Box>
                                            ) : (
                                                <Typography variant="body2" color="text.secondary">
                                                    {t('drugStats.kpiNoPositivesYet') || 'No positive detections'}
                                                </Typography>
                                            )}
                                        </Box>

                                        {/* Stats summary row */}
                                        <Box sx={{ display: 'flex', justifyContent: 'space-between', mb: 1.25 }}>
                                            <Typography variant="caption" color="text.secondary">
                                                <strong>{loc.samplesCount}</strong> {t('drugStats.samplesLabel') || 'Samples'}
                                            </Typography>
                                            <Typography variant="caption" color="text.secondary">
                                                <strong>{loc.totalDrugTests}</strong> {t('drugStats.screensLabel') || 'Screens'}
                                            </Typography>
                                            <Typography variant="caption" sx={{ color: loc.totalPositive > 0 ? '#ef4444' : 'text.secondary' }}>
                                                <strong>{loc.totalPositive}</strong> {t('drugStats.colPositive') || 'Positive'}
                                            </Typography>
                                        </Box>

                                        {/* Mini Ordered Top 3 */}
                                        {top3.length > 0 && (
                                            <>
                                                <Divider sx={{ my: 1 }} />
                                                <Typography variant="caption" color="text.secondary" sx={{ fontWeight: 600, display: 'block', mb: 0.5 }}>
                                                    {t('drugStats.top3Label') || 'Top Substances'}
                                                </Typography>
                                                <Box sx={{ display: 'flex', flexDirection: 'column', gap: 0.4 }}>
                                                    {top3.map((s) => (
                                                        <Box key={s.drugKey} sx={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center' }}>
                                                            <Typography variant="caption" color="text.primary" noWrap>
                                                                #{s.rank} <strong>{s.drugCode}</strong> {s.drugName ? `· ${s.drugName}` : ''}
                                                            </Typography>
                                                            <Typography
                                                                variant="caption"
                                                                sx={{
                                                                    fontWeight: 600,
                                                                    color: s.positiveCount > 0 ? '#ef4444' : 'text.secondary',
                                                                    whiteSpace: 'nowrap',
                                                                    ml: 1,
                                                                }}
                                                            >
                                                                {s.positiveCount}/{s.totalTested}
                                                            </Typography>
                                                        </Box>
                                                    ))}
                                                </Box>
                                            </>
                                        )}
                                    </CardContent>
                                </CardActionArea>
                            </Card>
                        );
                    })}
                </Box>
            </Box>

            {/* Selected Location Deep-Dive Panel */}
            {activeLocation && (
                <Box sx={{ display: 'flex', flexDirection: 'column', gap: 3 }}>
                    {/* Chart 7: Most Consumed Substances in Selected Location */}
                    <ChartCard
                        title={t('drugStats.chartLocationRankingTitle', { location: resolveLocName(activeLocation) }) || `Most Consumed Substances in ${resolveLocName(activeLocation)}`}
                        subtitle={t('drugStats.chartLocationRankingSubtitle') || 'Substances ordered from most consumed (#1) to least consumed'}
                        loading={loading}
                        empty={activeLocRankingData.length === 0}
                        height={activeLocBarHeight}
                        action={
                            <ToggleButtonGroup
                                size="small"
                                exclusive
                                value={locRankMetric}
                                onChange={(_, val) => val && setLocRankMetric(val)}
                            >
                                <ToggleButton value="positive" sx={{ textTransform: 'none', px: 1.5 }}>
                                    {t('drugStats.chartModeCount') || 'Positive Count'}
                                </ToggleButton>
                                <ToggleButton value="rate" sx={{ textTransform: 'none', px: 1.5 }}>
                                    {t('drugStats.chartModeRate') || 'Positivity Rate %'}
                                </ToggleButton>
                                <ToggleButton value="tested" sx={{ textTransform: 'none', px: 1.5 }}>
                                    {t('drugStats.chartModeTested') || 'Total Tested'}
                                </ToggleButton>
                            </ToggleButtonGroup>
                        }
                    >
                        <Box sx={{ width: '100%', height: '100%', direction: 'ltr' }}>
                            <ResponsiveContainer width="100%" height="100%">
                                <BarChart
                                    data={activeLocRankingData}
                                    layout="vertical"
                                    margin={{ top: 5, right: 28, left: 12, bottom: 5 }}
                                >
                                    <CartesianGrid strokeDasharray="3 3" stroke={dark ? '#334155' : '#e2e8f0'} />
                                    <XAxis
                                        type="number"
                                        stroke={dark ? '#94a3b8' : '#64748b'}
                                        fontSize={12}
                                        allowDecimals={locRankMetric === 'rate'}
                                        unit={locRankMetric === 'rate' ? '%' : ''}
                                    />
                                    <YAxis
                                        type="category"
                                        dataKey="shortLabel"
                                        width={68}
                                        stroke={dark ? '#cbd5e1' : '#334155'}
                                        fontSize={12}
                                        tickLine={false}
                                    />
                                    <Tooltip
                                        cursor={barHoverCursor}
                                        contentStyle={tooltipContentStyle}
                                        itemStyle={tooltipItemStyle}
                                        labelStyle={tooltipLabelStyle}
                                        formatter={(val: unknown, _name: unknown, props: any) => {
                                            const p = props?.payload;
                                            const unit = locRankMetric === 'rate' ? '%' : '';
                                            const detail = p
                                                ? `${val}${unit} (Pos: ${p.positiveCount} / ${p.totalTested}, Rate: ${p.positiveRate}%${p.cutOff !== null ? `, Cutoff: ${p.cutOff} ng/mL` : ''})`
                                                : `${val}${unit}`;
                                            return [detail, p ? `${p.drugName} (${p.drugCode})` : ''];
                                        }}
                                    />
                                    <Bar dataKey="value" radius={[0, 6, 6, 0]} maxBarSize={22}>
                                        {activeLocRankingData.map((entry, idx) => {
                                            let fill = '#0ea5e9';
                                            if (locRankMetric !== 'tested') {
                                                fill =
                                                    entry.positiveCount === 0
                                                        ? (dark ? '#475569' : '#cbd5e1')
                                                        : idx === 0
                                                            ? '#dc2626'
                                                            : idx <= 2
                                                                ? '#f97316'
                                                                : '#eab308';
                                            }
                                            return <Cell key={`loc-rank-${entry.drugCode}-${idx}`} fill={fill} />;
                                        })}
                                    </Bar>
                                </BarChart>
                            </ResponsiveContainer>
                        </Box>
                    </ChartCard>

                    {/* Chart 8: Location Outcome Donut + Software vs Visual Comparison */}
                    <Box
                        sx={{
                            display: 'grid',
                            gridTemplateColumns: { xs: '1fr', lg: '1fr 1.5fr' },
                            gap: 3,
                        }}
                    >
                        <ChartCard
                            title={t('drugStats.chartLocationDonutTitle', { location: resolveLocName(activeLocation) }) || `Outcome Breakdown — ${resolveLocName(activeLocation)}`}
                            loading={loading}
                            empty={activeLocDonutData.length === 0}
                            height={320}
                        >
                            <Box sx={{ position: 'relative', width: '100%', height: '100%' }}>
                                <ResponsiveContainer width="100%" height="100%">
                                    <PieChart>
                                        <Pie
                                            data={activeLocDonutData}
                                            dataKey="value"
                                            nameKey="name"
                                            cx="50%"
                                            cy="46%"
                                            innerRadius={58}
                                            outerRadius={92}
                                            paddingAngle={3}
                                        >
                                            {activeLocDonutData.map((entry, idx) => (
                                                <Cell key={`loc-donut-${idx}`} fill={entry.color} stroke="none" />
                                            ))}
                                        </Pie>
                                        <Tooltip
                                            contentStyle={tooltipContentStyle}
                                            itemStyle={tooltipItemStyle}
                                            labelStyle={tooltipLabelStyle}
                                        />
                                        <Legend verticalAlign="bottom" height={34} iconType="circle" />
                                    </PieChart>
                                </ResponsiveContainer>
                                <Box
                                    sx={{
                                        position: 'absolute',
                                        top: '46%',
                                        left: '50%',
                                        transform: 'translate(-50%, -50%)',
                                        textAlign: 'center',
                                        pointerEvents: 'none',
                                    }}
                                >
                                    <Typography variant="h5" sx={{ fontWeight: 800, color: 'text.primary', lineHeight: 1.1 }}>
                                        {activeLocation.totalDrugTests}
                                    </Typography>
                                    <Typography variant="caption" color="text.secondary">
                                        {t('drugStats.screensLabel') || 'Screens'}
                                    </Typography>
                                </Box>
                            </Box>
                        </ChartCard>

                        <ChartCard
                            title={t('drugStats.chartSwVsVisTitle', { location: resolveLocName(activeLocation) }) || `Software vs. Visual Positives — ${resolveLocName(activeLocation)}`}
                            subtitle={t('drugStats.chartSwVsVisSubtitle') || 'Compare analyzer software readings against visual operator readings'}
                            loading={loading}
                            empty={swVsVisData.length === 0}
                            height={320}
                        >
                            <Box sx={{ width: '100%', height: '100%', direction: 'ltr' }}>
                                <ResponsiveContainer width="100%" height="100%">
                                    <BarChart data={swVsVisData} margin={{ top: 10, right: 16, left: 0, bottom: 16 }}>
                                        <CartesianGrid strokeDasharray="3 3" stroke={dark ? '#334155' : '#e2e8f0'} />
                                        <XAxis dataKey="drugCode" stroke={dark ? '#94a3b8' : '#64748b'} fontSize={11} />
                                        <YAxis stroke={dark ? '#94a3b8' : '#64748b'} fontSize={12} allowDecimals={false} />
                                        <Tooltip
                                            cursor={barHoverCursor}
                                            contentStyle={tooltipContentStyle}
                                            itemStyle={tooltipItemStyle}
                                            labelStyle={tooltipLabelStyle}
                                            labelFormatter={(code, payload) => {
                                                const item = payload?.[0]?.payload;
                                                return item ? `${item.drugName} (${code})` : String(code);
                                            }}
                                        />
                                        <Legend verticalAlign="top" height={32} />
                                        <Bar
                                            dataKey="softwarePositive"
                                            name={t('drugStats.colSwPos') || 'SW Pos.'}
                                            fill="#6366f1"
                                            radius={[4, 4, 0, 0]}
                                            maxBarSize={26}
                                        />
                                        <Bar
                                            dataKey="visualPositive"
                                            name={t('drugStats.colVisPos') || 'Visual Pos.'}
                                            fill="#ec4899"
                                            radius={[4, 4, 0, 0]}
                                            maxBarSize={26}
                                        />
                                    </BarChart>
                                </ResponsiveContainer>
                            </Box>
                        </ChartCard>
                    </Box>

                    {/* Per-Location Detailed Ordered Substance Table */}
                    <RankedDrugStatsTable
                        rows={activeLocation.substances}
                        title={
                            t('drugStats.tableLocationDetailTitle', { location: resolveLocName(activeLocation) }) ||
                            `Detailed Substance Ranking — ${resolveLocName(activeLocation)} (Ordered by Most Consumed)`
                        }
                        mode="location"
                        dark={dark}
                        isRtl={isRtl}
                    />
                </Box>
            )}
        </Box>
    );
};

export default ByLocationDrugStatsView;
