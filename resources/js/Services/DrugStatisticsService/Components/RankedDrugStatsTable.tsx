import React from 'react';
import {
    Box,
    Chip,
    LinearProgress,
    Paper,
    Table,
    TableBody,
    TableCell,
    TableContainer,
    TableHead,
    TableRow,
    Typography,
} from '@mui/material';
import { useTranslation } from 'react-i18next';
import { DrugStatRow } from '@/models/drugStatistics/DrugStatisticsData';

interface RankedDrugStatsTableProps {
    rows: DrugStatRow[];
    title: string;
    mode: 'all' | 'location';
    dark: boolean;
    isRtl: boolean;
    emptyMessage?: string;
}

const RankedDrugStatsTable: React.FC<RankedDrugStatsTableProps> = ({
    rows,
    title,
    mode,
    dark,
    isRtl,
    emptyMessage,
}) => {
    const { t } = useTranslation();
    const startAlign = isRtl ? 'right' : 'left';
    const endAlign = isRtl ? 'left' : 'right';
    const headerBg = dark ? '#0f172a' : '#f8fafc';
    const headerColor = dark ? '#f1f5f9' : '#334155';

    const getRankChipColor = (rank: number, positiveCount: number): 'error' | 'warning' | 'info' | 'default' => {
        if (positiveCount === 0) return 'default';
        if (rank === 1) return 'error';
        if (rank === 2) return 'warning';
        if (rank === 3) return 'info';
        return 'default';
    };

    return (
        <Paper
            variant="outlined"
            sx={{
                p: 2.5,
                borderRadius: 2,
                backgroundColor: dark ? 'var(--clr-bg-content-dark, #1e293b)' : '#ffffff',
                borderColor: dark ? 'rgba(255,255,255,0.1)' : 'rgba(0,0,0,0.08)',
                direction: isRtl ? 'rtl' : 'ltr',
            }}
        >
            <Box sx={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', mb: 2, flexWrap: 'wrap', gap: 1 }}>
                <Typography variant="h6" color="text.primary" sx={{ fontWeight: 700 }}>
                    {title}
                </Typography>
                <Chip
                    size="small"
                    color="primary"
                    variant="outlined"
                    label={`${rows.length} ${t('tests.substances') || 'Substances'}`}
                />
            </Box>

            <TableContainer
                component={Paper}
                variant="outlined"
                sx={{
                    borderRadius: 1.5,
                    borderColor: dark ? 'rgba(255,255,255,0.08)' : 'rgba(0,0,0,0.08)',
                    backgroundColor: dark ? 'rgba(15, 23, 42, 0.35)' : '#ffffff',
                    overflowX: 'auto',
                }}
            >
                <Table size="small">
                    <TableHead>
                        <TableRow>
                            <TableCell align="center" sx={{ backgroundColor: headerBg, color: headerColor, fontWeight: 700, whiteSpace: 'nowrap' }}>
                                {t('drugStats.colRank') || 'Rank'}
                            </TableCell>
                            <TableCell align={startAlign} sx={{ backgroundColor: headerBg, color: headerColor, fontWeight: 700, whiteSpace: 'nowrap' }}>
                                {t('drugStats.colCode') || 'Code'}
                            </TableCell>
                            <TableCell align={startAlign} sx={{ backgroundColor: headerBg, color: headerColor, fontWeight: 700, whiteSpace: 'nowrap' }}>
                                {t('drugStats.colDrugName') || 'Drug Name'}
                            </TableCell>
                            <TableCell align={endAlign} sx={{ backgroundColor: headerBg, color: headerColor, fontWeight: 700, whiteSpace: 'nowrap' }}>
                                {t('drugStats.colCutOff') || 'Cutoff'}
                            </TableCell>
                            <TableCell align={endAlign} sx={{ backgroundColor: headerBg, color: headerColor, fontWeight: 700, whiteSpace: 'nowrap' }}>
                                {t('drugStats.colTested') || 'Tested'}
                            </TableCell>
                            <TableCell align={endAlign} sx={{ backgroundColor: headerBg, color: headerColor, fontWeight: 700, whiteSpace: 'nowrap' }}>
                                {t('drugStats.colPositive') || 'Positive'}
                            </TableCell>
                            <TableCell align={endAlign} sx={{ backgroundColor: headerBg, color: headerColor, fontWeight: 700, whiteSpace: 'nowrap' }}>
                                {t('drugStats.colNegative') || 'Negative'}
                            </TableCell>
                            <TableCell align={endAlign} sx={{ backgroundColor: headerBg, color: headerColor, fontWeight: 700, whiteSpace: 'nowrap' }}>
                                {t('drugStats.colAbnormal') || 'Invalid / Abn.'}
                            </TableCell>
                            <TableCell align={startAlign} sx={{ backgroundColor: headerBg, color: headerColor, fontWeight: 700, minWidth: 140, whiteSpace: 'nowrap' }}>
                                {t('drugStats.colPositiveRate') || 'Positivity Rate'}
                            </TableCell>
                            <TableCell align={endAlign} sx={{ backgroundColor: headerBg, color: headerColor, fontWeight: 700, whiteSpace: 'nowrap' }}>
                                {t('drugStats.colSwPos') || 'SW Pos.'}
                            </TableCell>
                            <TableCell align={endAlign} sx={{ backgroundColor: headerBg, color: headerColor, fontWeight: 700, whiteSpace: 'nowrap' }}>
                                {t('drugStats.colVisPos') || 'Visual Pos.'}
                            </TableCell>
                            <TableCell align={endAlign} sx={{ backgroundColor: headerBg, color: headerColor, fontWeight: 700, whiteSpace: 'nowrap' }}>
                                {mode === 'all'
                                    ? (t('drugStats.colLocationsDetected') || 'Locations')
                                    : (t('drugStats.colShare') || 'Share of Pos.')}
                            </TableCell>
                        </TableRow>
                    </TableHead>
                    <TableBody>
                        {rows.length > 0 ? (
                            rows.map((row) => (
                                <TableRow key={row.drugKey} hover sx={{ '&:last-child td, &:last-child th': { border: 0 } }}>
                                    <TableCell align="center">
                                        <Chip
                                            size="small"
                                            label={`#${row.rank}`}
                                            color={getRankChipColor(row.rank, row.positiveCount)}
                                            variant={row.positiveCount > 0 && row.rank <= 3 ? 'filled' : 'outlined'}
                                            sx={{ height: 22, fontWeight: 700, fontSize: '0.72rem' }}
                                        />
                                    </TableCell>
                                    <TableCell align={startAlign} sx={{ whiteSpace: 'nowrap' }}>
                                        <Box
                                            component="span"
                                            sx={{
                                                display: 'inline-block',
                                                px: 1,
                                                py: 0.25,
                                                borderRadius: 1,
                                                fontFamily: 'monospace',
                                                fontSize: '0.78rem',
                                                fontWeight: 700,
                                                backgroundColor: dark ? 'rgba(56, 189, 248, 0.14)' : 'rgba(14, 165, 233, 0.1)',
                                                color: dark ? '#7dd3fc' : '#0369a1',
                                            }}
                                        >
                                            {row.drugCode}
                                        </Box>
                                    </TableCell>
                                    <TableCell align={startAlign}>
                                        <Box sx={{ display: 'flex', alignItems: 'center', gap: 1 }}>
                                            <Typography
                                                variant="body2"
                                                sx={{
                                                    fontWeight: row.isMapped ? 600 : 400,
                                                    color: row.isMapped ? 'text.primary' : 'text.secondary',
                                                }}
                                            >
                                                {row.drugName || '—'}
                                            </Typography>
                                            {!row.isMapped && (
                                                <Chip
                                                    size="small"
                                                    label={t('drugStats.unmappedBadge') || 'Unmapped'}
                                                    variant="outlined"
                                                    sx={{ height: 18, fontSize: '0.65rem' }}
                                                />
                                            )}
                                        </Box>
                                    </TableCell>
                                    <TableCell align={endAlign} sx={{ whiteSpace: 'nowrap', fontVariantNumeric: 'tabular-nums' }}>
                                        {row.cutOff !== null ? (
                                            <Box component="span" sx={{ direction: 'ltr', unicodeBidi: 'isolate' }}>
                                                {row.cutOff}{' '}
                                                <Typography component="span" variant="caption" color="text.secondary">
                                                    ng/mL
                                                </Typography>
                                            </Box>
                                        ) : (
                                            '—'
                                        )}
                                    </TableCell>
                                    <TableCell align={endAlign} sx={{ fontWeight: 600, fontVariantNumeric: 'tabular-nums' }}>
                                        {row.totalTested}
                                    </TableCell>
                                    <TableCell align={endAlign} sx={{ fontVariantNumeric: 'tabular-nums' }}>
                                        <Typography
                                            variant="body2"
                                            sx={{
                                                fontWeight: 700,
                                                color: row.positiveCount > 0 ? '#ef4444' : 'text.secondary',
                                            }}
                                        >
                                            {row.positiveCount}
                                        </Typography>
                                    </TableCell>
                                    <TableCell align={endAlign} sx={{ color: '#10b981', fontWeight: 500, fontVariantNumeric: 'tabular-nums' }}>
                                        {row.negativeCount}
                                    </TableCell>
                                    <TableCell
                                        align={endAlign}
                                        sx={{
                                            color: row.abnormalCount > 0 ? '#f59e0b' : 'text.secondary',
                                            fontWeight: row.abnormalCount > 0 ? 600 : 400,
                                            fontVariantNumeric: 'tabular-nums',
                                        }}
                                    >
                                        {row.abnormalCount}
                                    </TableCell>
                                    <TableCell align={startAlign}>
                                        <Box sx={{ display: 'flex', alignItems: 'center', gap: 1 }}>
                                            <Box sx={{ flex: 1, minWidth: 64 }}>
                                                <LinearProgress
                                                    variant="determinate"
                                                    value={Math.min(100, row.positiveRate)}
                                                    color={row.positiveRate >= 20 ? 'error' : row.positiveRate > 0 ? 'warning' : 'success'}
                                                    sx={{ height: 7, borderRadius: 4 }}
                                                />
                                            </Box>
                                            <Typography
                                                variant="caption"
                                                sx={{ fontWeight: 700, minWidth: 44, textAlign: endAlign, fontVariantNumeric: 'tabular-nums' }}
                                            >
                                                {row.positiveRate.toFixed(1)}%
                                            </Typography>
                                        </Box>
                                    </TableCell>
                                    <TableCell align={endAlign} sx={{ fontVariantNumeric: 'tabular-nums' }}>
                                        {row.softwarePositiveCount}
                                    </TableCell>
                                    <TableCell align={endAlign} sx={{ fontVariantNumeric: 'tabular-nums' }}>
                                        {row.visualPositiveCount}
                                    </TableCell>
                                    <TableCell align={endAlign} sx={{ fontWeight: 600, fontVariantNumeric: 'tabular-nums' }}>
                                        {mode === 'all'
                                            ? (row.locationsDetectedCount ?? 0)
                                            : `${row.shareOfPositives.toFixed(1)}%`}
                                    </TableCell>
                                </TableRow>
                            ))
                        ) : (
                            <TableRow>
                                <TableCell colSpan={12} align="center" sx={{ py: 4, color: 'text.secondary' }}>
                                    {emptyMessage || t('drugStats.emptyLocationData') || 'No drug test rows recorded under the current filters.'}
                                </TableCell>
                            </TableRow>
                        )}
                    </TableBody>
                </Table>
            </TableContainer>
        </Paper>
    );
};

export default RankedDrugStatsTable;
