import React, { useMemo, useState } from 'react';
import {
    Area,
    Bar,
    BarChart,
    CartesianGrid,
    Cell,
    ComposedChart,
    Legend,
    Line,
    LineChart,
    Pie,
    PieChart,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';
import { Box, ToggleButton, ToggleButtonGroup, Typography } from '@mui/material';
import { useTranslation } from 'react-i18next';
import ChartCard from '@/Components/Charts/ChartCard';
import { DrugStatisticsPayload } from '@/models/drugStatistics/DrugStatisticsData';
import DrugConsumptionHeatmap from './DrugConsumptionHeatmap';
import RankedDrugStatsTable from './RankedDrugStatsTable';

interface AllLocationsDrugStatsViewProps {
    data: DrugStatisticsPayload;
    loading: boolean;
    dark: boolean;
    isRtl: boolean;
    onDrillIntoLocation: (locationKey: string) => void;
}

const AllLocationsDrugStatsView: React.FC<AllLocationsDrugStatsViewProps> = ({
    data,
    loading,
    dark,
    isRtl,
    onDrillIntoLocation,
}) => {
    const { t } = useTranslation();
    const hasAnyPositives = data.kpis.totalPositive > 0;

    const [rankMetric, setRankMetric] = useState<'positive' | 'rate' | 'tested'>(
        hasAnyPositives ? 'positive' : 'tested'
    );
    const [stackedMode, setStackedMode] = useState<'absolute' | 'percent'>('absolute');
    const [trendMode, setTrendMode] = useState<'summary' | 'top5'>('summary');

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

    // Chart 1: Ranked Horizontal Bar Chart
    const rankingChartData = useMemo(() => {
        return data.allLocations.slice(0, 16).map((row) => ({
            label: `${row.drugCode}${row.drugName ? ` — ${row.drugName}` : ''}`,
            shortLabel: row.drugCode,
            drugName: row.drugName || row.drugCode,
            drugCode: row.drugCode,
            cutOff: row.cutOff,
            positiveCount: row.positiveCount,
            positiveRate: row.positiveRate,
            totalTested: row.totalTested,
            value:
                rankMetric === 'positive'
                    ? row.positiveCount
                    : rankMetric === 'rate'
                        ? row.positiveRate
                        : row.totalTested,
        }));
    }, [data.allLocations, rankMetric]);

    // Chart 2: Outcome Donut
    const outcomeDonutData = useMemo(() => {
        return [
            { name: t('drugStats.colPositive') || 'Positive', value: data.kpis.totalPositive, color: '#ef4444' },
            { name: t('drugStats.colNegative') || 'Negative', value: data.kpis.totalNegative, color: '#10b981' },
            { name: t('drugStats.colAbnormal') || 'Invalid / Abnormal', value: data.kpis.totalAbnormal, color: '#f59e0b' },
        ].filter((item) => item.value > 0);
    }, [data.kpis, t]);

    // Chart 3: Per-Drug Stacked Outcome Breakdown
    const stackedChartData = useMemo(() => {
        return data.allLocations.map((row) => {
            if (stackedMode === 'percent') {
                const denom = row.totalTested || 1;
                return {
                    drugCode: row.drugCode,
                    drugName: row.drugName || row.drugCode,
                    positive: Number(((row.positiveCount / denom) * 100).toFixed(1)),
                    negative: Number(((row.negativeCount / denom) * 100).toFixed(1)),
                    abnormal: Number(((row.abnormalCount / denom) * 100).toFixed(1)),
                };
            }

            return {
                drugCode: row.drugCode,
                drugName: row.drugName || row.drugCode,
                positive: row.positiveCount,
                negative: row.negativeCount,
                abnormal: row.abnormalCount,
            };
        });
    }, [data.allLocations, stackedMode]);

    // Chart 4: Time Series
    const trendChartData = useMemo(() => {
        return data.timeSeries.map((pt) => ({
            ...pt,
            ...pt.topDrugs,
        }));
    }, [data.timeSeries]);

    const rankBarHeight = Math.max(320, rankingChartData.length * 28);

    return (
        <Box sx={{ display: 'flex', flexDirection: 'column', gap: 3 }}>
            {/* Row 1: Chart 1 (Most Consumed Horizontal Ranking) + Chart 2 (Outcome Donut) */}
            <Box
                sx={{
                    display: 'grid',
                    gridTemplateColumns: { xs: '1fr', lg: '2fr 1fr' },
                    gap: 3,
                }}
            >
                <ChartCard
                    title={t('drugStats.chartMostConsumedTitle') || 'Most Consumed Substances Ranking'}
                    subtitle={t('drugStats.chartMostConsumedSubtitle') || 'Ordered from highest to lowest positive detections'}
                    loading={loading}
                    empty={rankingChartData.length === 0}
                    height={rankBarHeight}
                    action={
                        <ToggleButtonGroup
                            size="small"
                            exclusive
                            value={rankMetric}
                            onChange={(_, val) => val && setRankMetric(val)}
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
                                data={rankingChartData}
                                layout="vertical"
                                margin={{ top: 5, right: 28, left: 12, bottom: 5 }}
                            >
                                <CartesianGrid strokeDasharray="3 3" stroke={dark ? '#334155' : '#e2e8f0'} />
                                <XAxis
                                    type="number"
                                    stroke={dark ? '#94a3b8' : '#64748b'}
                                    fontSize={12}
                                    allowDecimals={rankMetric === 'rate'}
                                    unit={rankMetric === 'rate' ? '%' : ''}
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
                                        const unit = rankMetric === 'rate' ? '%' : '';
                                        const detail = p
                                            ? `${val}${unit} (Pos: ${p.positiveCount} / ${p.totalTested}, Rate: ${p.positiveRate}%${p.cutOff !== null ? `, Cutoff: ${p.cutOff} ng/mL` : ''})`
                                            : `${val}${unit}`;
                                        return [detail, p ? `${p.drugName} (${p.drugCode})` : ''];
                                    }}
                                />
                                <Bar dataKey="value" radius={[0, 6, 6, 0]} maxBarSize={22}>
                                    {rankingChartData.map((entry, idx) => {
                                        let fill = '#0ea5e9';
                                        if (rankMetric !== 'tested') {
                                            fill =
                                                entry.positiveCount === 0
                                                    ? (dark ? '#475569' : '#cbd5e1')
                                                    : idx === 0
                                                        ? '#dc2626'
                                                        : idx <= 2
                                                            ? '#f97316'
                                                            : '#eab308';
                                        }
                                        return <Cell key={`rank-cell-${entry.drugCode}-${idx}`} fill={fill} />;
                                    })}
                                </Bar>
                            </BarChart>
                        </ResponsiveContainer>
                    </Box>
                </ChartCard>

                <ChartCard
                    title={t('drugStats.chartOutcomeDonutTitle') || 'Overall Result Distribution'}
                    subtitle={t('drugStats.chartOutcomeDonutSubtitle') || 'Positive, Negative, and Invalid/Abnormal screens'}
                    loading={loading}
                    empty={outcomeDonutData.length === 0}
                    height={360}
                >
                    <Box sx={{ position: 'relative', width: '100%', height: '100%' }}>
                        <ResponsiveContainer width="100%" height="100%">
                            <PieChart>
                                <Pie
                                    data={outcomeDonutData}
                                    dataKey="value"
                                    nameKey="name"
                                    cx="50%"
                                    cy="46%"
                                    innerRadius={64}
                                    outerRadius={100}
                                    paddingAngle={3}
                                >
                                    {outcomeDonutData.map((entry, idx) => (
                                        <Cell key={`donut-cell-${idx}`} fill={entry.color} stroke="none" />
                                    ))}
                                </Pie>
                                <Tooltip
                                    contentStyle={tooltipContentStyle}
                                    itemStyle={tooltipItemStyle}
                                    labelStyle={tooltipLabelStyle}
                                    formatter={(val: unknown, name: unknown) => {
                                        const num = Number(val) || 0;
                                        const pct = data.kpis.totalDrugTests > 0
                                            ? ((num / data.kpis.totalDrugTests) * 100).toFixed(1)
                                            : '0.0';
                                        return [`${num} (${pct}%)`, String(name)];
                                    }}
                                />
                                <Legend verticalAlign="bottom" height={36} iconType="circle" />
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
                                {data.kpis.totalDrugTests}
                            </Typography>
                            <Typography variant="caption" color="text.secondary">
                                {t('drugStats.screensLabel') || 'Screens'}
                            </Typography>
                        </Box>
                    </Box>
                </ChartCard>
            </Box>

            {/* Row 2: Chart 3 (Per-Drug Stacked Breakdown) + Chart 4 (Consumption Trend Over Time) */}
            <Box
                sx={{
                    display: 'grid',
                    gridTemplateColumns: { xs: '1fr', lg: '1fr 1fr' },
                    gap: 3,
                }}
            >
                <ChartCard
                    title={t('drugStats.chartStackedTitle') || 'Per-Drug Outcome Breakdown'}
                    subtitle={t('drugStats.chartStackedSubtitle') || 'Compare positive, negative, and invalid results per substance'}
                    loading={loading}
                    empty={stackedChartData.length === 0}
                    height={340}
                    action={
                        <ToggleButtonGroup
                            size="small"
                            exclusive
                            value={stackedMode}
                            onChange={(_, val) => val && setStackedMode(val)}
                        >
                            <ToggleButton value="absolute" sx={{ textTransform: 'none', px: 1.5 }}>
                                {t('drugStats.chartModeAbsolute') || 'Counts'}
                            </ToggleButton>
                            <ToggleButton value="percent" sx={{ textTransform: 'none', px: 1.5 }}>
                                {t('drugStats.chartModePercent') || '100% Share'}
                            </ToggleButton>
                        </ToggleButtonGroup>
                    }
                >
                    <Box sx={{ width: '100%', height: '100%', direction: 'ltr' }}>
                        <ResponsiveContainer width="100%" height="100%">
                            <BarChart data={stackedChartData} margin={{ top: 10, right: 16, left: 0, bottom: 20 }}>
                                <CartesianGrid strokeDasharray="3 3" stroke={dark ? '#334155' : '#e2e8f0'} />
                                <XAxis
                                    dataKey="drugCode"
                                    stroke={dark ? '#94a3b8' : '#64748b'}
                                    fontSize={11}
                                    interval={0}
                                    angle={-25}
                                    textAnchor="end"
                                />
                                <YAxis
                                    stroke={dark ? '#94a3b8' : '#64748b'}
                                    fontSize={12}
                                    allowDecimals={false}
                                    domain={stackedMode === 'percent' ? [0, 100] : ['auto', 'auto']}
                                    unit={stackedMode === 'percent' ? '%' : ''}
                                />
                                <Tooltip
                                    cursor={barHoverCursor}
                                    contentStyle={tooltipContentStyle}
                                    itemStyle={tooltipItemStyle}
                                    labelStyle={tooltipLabelStyle}
                                    labelFormatter={(code, payload) => {
                                        const item = payload?.[0]?.payload;
                                        return item ? `${item.drugName} (${code})` : String(code);
                                    }}
                                    formatter={(val: unknown, name: unknown) => [
                                        stackedMode === 'percent' ? `${val}%` : `${val}`,
                                        String(name),
                                    ]}
                                />
                                <Legend verticalAlign="top" height={32} iconType="circle" />
                                <Bar
                                    dataKey="positive"
                                    stackId="outcomes"
                                    name={t('drugStats.colPositive') || 'Positive'}
                                    fill="#ef4444"
                                    maxBarSize={32}
                                />
                                <Bar
                                    dataKey="abnormal"
                                    stackId="outcomes"
                                    name={t('drugStats.colAbnormal') || 'Invalid / Abn.'}
                                    fill="#f59e0b"
                                    maxBarSize={32}
                                />
                                <Bar
                                    dataKey="negative"
                                    stackId="outcomes"
                                    name={t('drugStats.colNegative') || 'Negative'}
                                    fill="#10b981"
                                    radius={[4, 4, 0, 0]}
                                    maxBarSize={32}
                                />
                            </BarChart>
                        </ResponsiveContainer>
                    </Box>
                </ChartCard>

                <ChartCard
                    title={t('drugStats.chartTrendTitle') || 'Drug Consumption Trend Over Time'}
                    subtitle={t('drugStats.chartTrendSubtitle') || 'Daily positive detections and positivity rate'}
                    loading={loading}
                    empty={trendChartData.length === 0}
                    height={340}
                    action={
                        <ToggleButtonGroup
                            size="small"
                            exclusive
                            value={trendMode}
                            onChange={(_, val) => val && setTrendMode(val)}
                        >
                            <ToggleButton value="summary" sx={{ textTransform: 'none', px: 1.5 }}>
                                {t('drugStats.chartTrendModeSummary') || 'Positives & Rate'}
                            </ToggleButton>
                            <ToggleButton value="top5" sx={{ textTransform: 'none', px: 1.5 }}>
                                {t('drugStats.chartTrendModeTop5') || 'Top 5 Substances'}
                            </ToggleButton>
                        </ToggleButtonGroup>
                    }
                >
                    <Box sx={{ width: '100%', height: '100%', direction: 'ltr' }}>
                        <ResponsiveContainer width="100%" height="100%">
                            {trendMode === 'summary' ? (
                                <ComposedChart data={trendChartData} margin={{ top: 10, right: 20, left: 0, bottom: 10 }}>
                                    <CartesianGrid strokeDasharray="3 3" stroke={dark ? '#334155' : '#e2e8f0'} />
                                    <XAxis dataKey="label" stroke={dark ? '#94a3b8' : '#64748b'} fontSize={11} />
                                    <YAxis
                                        yAxisId="left"
                                        stroke={dark ? '#94a3b8' : '#64748b'}
                                        fontSize={12}
                                        allowDecimals={false}
                                    />
                                    <YAxis
                                        yAxisId="right"
                                        orientation="right"
                                        stroke="#f97316"
                                        fontSize={12}
                                        unit="%"
                                    />
                                    <Tooltip
                                        cursor={barHoverCursor}
                                        contentStyle={tooltipContentStyle}
                                        itemStyle={tooltipItemStyle}
                                        labelStyle={tooltipLabelStyle}
                                    />
                                    <Legend verticalAlign="top" height={32} />
                                    <Area
                                        yAxisId="left"
                                        type="monotone"
                                        dataKey="totalTested"
                                        name={t('drugStats.colTested') || 'Tested'}
                                        fill={dark ? 'rgba(56, 189, 248, 0.16)' : 'rgba(14, 165, 233, 0.14)'}
                                        stroke="#0ea5e9"
                                        strokeWidth={2}
                                    />
                                    <Bar
                                        yAxisId="left"
                                        dataKey="positiveCount"
                                        name={t('drugStats.colPositive') || 'Positive'}
                                        fill="#ef4444"
                                        radius={[4, 4, 0, 0]}
                                        maxBarSize={28}
                                    />
                                    <Line
                                        yAxisId="right"
                                        type="monotone"
                                        dataKey="positivityRate"
                                        name={t('drugStats.colPositiveRate') || 'Positivity Rate %'}
                                        stroke="#f97316"
                                        strokeWidth={2.5}
                                        dot={{ r: 3 }}
                                    />
                                </ComposedChart>
                            ) : (
                                <LineChart data={trendChartData} margin={{ top: 10, right: 20, left: 0, bottom: 10 }}>
                                    <CartesianGrid strokeDasharray="3 3" stroke={dark ? '#334155' : '#e2e8f0'} />
                                    <XAxis dataKey="label" stroke={dark ? '#94a3b8' : '#64748b'} fontSize={11} />
                                    <YAxis stroke={dark ? '#94a3b8' : '#64748b'} fontSize={12} allowDecimals={false} />
                                    <Tooltip
                                        contentStyle={tooltipContentStyle}
                                        itemStyle={tooltipItemStyle}
                                        labelStyle={tooltipLabelStyle}
                                    />
                                    <Legend verticalAlign="top" height={32} />
                                    {data.topDrugSeries.map((series) => (
                                        <Line
                                            key={series.drugCode}
                                            type="monotone"
                                            dataKey={series.drugCode}
                                            name={series.drugName ? `${series.drugCode} (${series.drugName})` : series.drugCode}
                                            stroke={series.color}
                                            strokeWidth={2.5}
                                            dot={{ r: 3 }}
                                        />
                                    ))}
                                </LineChart>
                            )}
                        </ResponsiveContainer>
                    </Box>
                </ChartCard>
            </Box>

            {/* Row 3: Chart 5 (Location × Substance Consumption Heatmap Matrix) */}
            <ChartCard
                title={t('drugStats.chartHeatmapTitle') || 'Location × Substance Consumption Matrix'}
                subtitle={t('drugStats.chartHeatmapSubtitle') || 'Click any location row to inspect its ordered substance ranking (★ marks #1 per location)'}
                loading={loading}
                empty={data.heatmap.locations.length === 0 || data.heatmap.drugs.length === 0}
                height="auto"
            >
                <DrugConsumptionHeatmap
                    heatmap={data.heatmap}
                    dark={dark}
                    isRtl={isRtl}
                    onSelectLocation={onDrillIntoLocation}
                />
            </ChartCard>

            {/* Row 4: Detailed All-Locations Ordered Drug Statistics Table */}
            <RankedDrugStatsTable
                rows={data.allLocations}
                title={t('drugStats.tableAllLocationsTitle') || 'Detailed Drug Statistics — All Locations (Ordered by Most Consumed)'}
                mode="all"
                dark={dark}
                isRtl={isRtl}
            />
        </Box>
    );
};

export default AllLocationsDrugStatsView;
