import React from 'react';
import {
    Box,
    Chip,
    Paper,
    Table,
    TableBody,
    TableCell,
    TableContainer,
    TableHead,
    TableRow,
    Tooltip,
    Typography,
} from '@mui/material';
import StarIcon from '@mui/icons-material/Star';
import { useTranslation } from 'react-i18next';
import { DrugHeatmapData } from '@/models/drugStatistics/DrugStatisticsData';

interface DrugConsumptionHeatmapProps {
    heatmap: DrugHeatmapData;
    dark: boolean;
    isRtl: boolean;
    onSelectLocation?: (locationKey: string) => void;
}

const getHeatCellColors = (
    positiveCount: number,
    totalTested: number,
    maxPositive: number,
    dark: boolean
): { bg: string; fg: string } => {
    if (totalTested === 0) {
        return {
            bg: dark ? 'rgba(15, 23, 42, 0.25)' : '#f8fafc',
            fg: dark ? '#475569' : '#cbd5e1',
        };
    }

    if (positiveCount === 0) {
        return {
            bg: dark ? 'rgba(16, 185, 129, 0.08)' : 'rgba(16, 185, 129, 0.06)',
            fg: dark ? '#94a3b8' : '#64748b',
        };
    }

    const intensity = maxPositive > 0 ? Math.min(1, positiveCount / maxPositive) : 0;

    if (intensity >= 0.75) {
        return {
            bg: dark ? 'rgba(239, 68, 68, 0.65)' : 'rgba(220, 38, 38, 0.82)',
            fg: '#ffffff',
        };
    }

    if (intensity >= 0.4) {
        return {
            bg: dark ? 'rgba(249, 115, 22, 0.5)' : 'rgba(249, 115, 22, 0.72)',
            fg: '#ffffff',
        };
    }

    return {
        bg: dark ? 'rgba(245, 158, 11, 0.32)' : 'rgba(251, 191, 36, 0.35)',
        fg: dark ? '#fde68a' : '#92400e',
    };
};

const DrugConsumptionHeatmap: React.FC<DrugConsumptionHeatmapProps> = ({
    heatmap,
    dark,
    isRtl,
    onSelectLocation,
}) => {
    const { t } = useTranslation();
    const { drugs, locations, maxPositive } = heatmap;
    const tooltipSlotProps = {
        tooltip: {
            sx: {
                backgroundColor: dark ? '#0f172a' : '#ffffff',
                color: dark ? '#f8fafc' : '#0f172a',
                border: dark ? '1px solid rgba(255, 255, 255, 0.16)' : '1px solid #cbd5e1',
                boxShadow: dark
                    ? '0 8px 24px rgba(0, 0, 0, 0.45)'
                    : '0 8px 20px rgba(15, 23, 42, 0.12)',
                borderRadius: '10px',
                px: 1.25,
                py: 0.75,
            },
        },
        arrow: {
            sx: {
                color: dark ? '#0f172a' : '#ffffff',
            },
        },
    };

    if (!drugs.length || !locations.length) {
        return (
            <Box sx={{ py: 5, textAlign: 'center' }}>
                <Typography variant="body2" color="text.secondary">
                    {t('charts.noData') || 'No chart data available for the selected filters.'}
                </Typography>
            </Box>
        );
    }

    return (
        <Box sx={{ width: '100%' }}>
            <TableContainer
                component={Paper}
                variant="outlined"
                sx={{
                    borderRadius: 2,
                    borderColor: dark ? 'rgba(255,255,255,0.1)' : 'rgba(0,0,0,0.08)',
                    backgroundColor: dark ? 'rgba(15, 23, 42, 0.4)' : '#ffffff',
                    maxHeight: 420,
                    overflow: 'auto',
                    direction: isRtl ? 'rtl' : 'ltr',
                }}
            >
                <Table size="small" stickyHeader>
                    <TableHead>
                        <TableRow>
                            <TableCell
                                align={isRtl ? 'right' : 'left'}
                                sx={{
                                    minWidth: 200,
                                    fontWeight: 700,
                                    backgroundColor: dark ? '#0f172a' : '#f1f5f9',
                                    color: dark ? '#f8fafc' : '#1e293b',
                                    position: 'sticky',
                                    left: isRtl ? undefined : 0,
                                    right: isRtl ? 0 : undefined,
                                    zIndex: 4,
                                }}
                            >
                                {t('common.location') || 'Location'}
                            </TableCell>
                            {drugs.map((drug) => (
                                <TableCell
                                    key={drug.drugKey}
                                    align="center"
                                    sx={{
                                        minWidth: 68,
                                        px: 0.75,
                                        backgroundColor: dark ? '#0f172a' : '#f1f5f9',
                                        color: dark ? '#f8fafc' : '#1e293b',
                                        fontWeight: 700,
                                    }}
                                >
                                    <Tooltip
                                        title={`${drug.drugName || drug.drugCode} (${drug.drugCode})${drug.cutOff !== null ? ` • Cutoff: ${drug.cutOff} ng/mL` : ''}`}
                                        arrow
                                        placement="top"
                                        slotProps={tooltipSlotProps}
                                    >
                                        <Box sx={{ display: 'flex', flexDirection: 'column', alignItems: 'center' }}>
                                            <Typography variant="caption" sx={{ fontWeight: 700, fontFamily: 'monospace' }}>
                                                {drug.drugCode}
                                            </Typography>
                                            <Typography variant="caption" sx={{ fontSize: '0.65rem', color: 'text.secondary' }}>
                                                {drug.positiveCount}+
                                            </Typography>
                                        </Box>
                                    </Tooltip>
                                </TableCell>
                            ))}
                        </TableRow>
                    </TableHead>
                    <TableBody>
                        {locations.map((loc) => (
                            <TableRow
                                key={loc.locationKey}
                                hover
                                onClick={() => onSelectLocation && onSelectLocation(loc.locationKey)}
                                sx={{
                                    cursor: onSelectLocation ? 'pointer' : 'default',
                                }}
                            >
                                <TableCell
                                    align={isRtl ? 'right' : 'left'}
                                    sx={{
                                        fontWeight: 600,
                                        backgroundColor: dark ? '#1e293b' : '#ffffff',
                                        position: 'sticky',
                                        left: isRtl ? undefined : 0,
                                        right: isRtl ? 0 : undefined,
                                        zIndex: 2,
                                        borderInlineEnd: '1px solid',
                                        borderColor: dark ? 'rgba(255,255,255,0.08)' : 'rgba(0,0,0,0.08)',
                                    }}
                                >
                                    <Box sx={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 1 }}>
                                        <Box>
                                            <Typography variant="body2" sx={{ fontWeight: 600, color: 'text.primary' }}>
                                                {loc.isUnassigned
                                                    ? (t('drugStats.unassignedLocation') || loc.locationName)
                                                    : loc.locationName}
                                            </Typography>
                                            <Typography variant="caption" color="text.secondary">
                                                {loc.totalDrugTests} {t('drugStats.screensLabel') || 'Screens'}
                                            </Typography>
                                        </Box>
                                        <Chip
                                            size="small"
                                            label={`${loc.totalPositive}+`}
                                            color={loc.totalPositive > 0 ? 'error' : 'default'}
                                            variant={loc.totalPositive > 0 ? 'filled' : 'outlined'}
                                            sx={{ height: 20, fontSize: '0.7rem', fontWeight: 700 }}
                                        />
                                    </Box>
                                </TableCell>
                                {drugs.map((drug) => {
                                    const cell = loc.cells[drug.drugKey] || {
                                        positiveCount: 0,
                                        totalTested: 0,
                                        positiveRate: 0,
                                        isLocationTop: false,
                                    };
                                    const colors = getHeatCellColors(cell.positiveCount, cell.totalTested, maxPositive, dark);

                                    return (
                                        <TableCell
                                            key={`${loc.locationKey}-${drug.drugKey}`}
                                            align="center"
                                            sx={{
                                                p: 0.5,
                                                backgroundColor: colors.bg,
                                                color: colors.fg,
                                                borderLeft: '1px solid',
                                                borderColor: dark ? 'rgba(255,255,255,0.05)' : 'rgba(0,0,0,0.04)',
                                            }}
                                        >
                                            <Tooltip
                                                arrow
                                                slotProps={tooltipSlotProps}
                                                title={
                                                    <Box sx={{ p: 0.25 }}>
                                                        <Typography
                                                            variant="caption"
                                                            sx={{
                                                                fontWeight: 700,
                                                                display: 'block',
                                                                color: dark ? '#f8fafc' : '#0f172a',
                                                            }}
                                                        >
                                                            {loc.locationName} — {drug.drugName || drug.drugCode} ({drug.drugCode})
                                                        </Typography>
                                                        <Typography
                                                            variant="caption"
                                                            sx={{
                                                                display: 'block',
                                                                color: dark ? '#e2e8f0' : '#334155',
                                                            }}
                                                        >
                                                            Positive: {cell.positiveCount} / {cell.totalTested} ({cell.positiveRate}%)
                                                        </Typography>
                                                        {cell.isLocationTop && (
                                                            <Typography
                                                                variant="caption"
                                                                sx={{
                                                                    display: 'block',
                                                                    color: dark ? '#fde047' : '#b45309',
                                                                    fontWeight: 700,
                                                                }}
                                                            >
                                                                ★ #1 Most Consumed in this location
                                                            </Typography>
                                                        )}
                                                    </Box>
                                                }
                                            >
                                                <Box
                                                    sx={{
                                                        display: 'flex',
                                                        flexDirection: 'column',
                                                        alignItems: 'center',
                                                        justifyContent: 'center',
                                                        minHeight: 34,
                                                        fontVariantNumeric: 'tabular-nums',
                                                    }}
                                                >
                                                    <Box sx={{ display: 'flex', alignItems: 'center', gap: 0.25 }}>
                                                        {cell.isLocationTop && (
                                                            <StarIcon sx={{ fontSize: 12, color: '#fde047' }} />
                                                        )}
                                                        <Typography variant="caption" sx={{ fontWeight: 700, color: colors.fg }}>
                                                            {cell.totalTested > 0 ? cell.positiveCount : '—'}
                                                        </Typography>
                                                    </Box>
                                                    {cell.totalTested > 0 && (
                                                        <Typography variant="caption" sx={{ fontSize: '0.62rem', opacity: 0.85, color: colors.fg }}>
                                                            {cell.positiveCount > 0 ? `${cell.positiveRate}%` : `/${cell.totalTested}`}
                                                        </Typography>
                                                    )}
                                                </Box>
                                            </Tooltip>
                                        </TableCell>
                                    );
                                })}
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </TableContainer>
        </Box>
    );
};

export default DrugConsumptionHeatmap;
