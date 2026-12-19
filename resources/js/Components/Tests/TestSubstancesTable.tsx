import React from 'react';
import {
    Box,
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
import PatientTest from '@/models/patient/PatientTest';

export interface TestSubstancesTableProps {
    tests?: PatientTest[] | null;
    dark: boolean;
    isRtl: boolean;
    size?: 'small' | 'medium';
    stickyHeader?: boolean;
    maxHeight?: number | string;
    emptyMessage?: string;
}

export const formatCutOffDisplay = (
    cutOff?: number | null,
    notConfiguredLabel = 'Not configured'
): string => {
    if (cutOff === null || cutOff === undefined) {
        return notConfiguredLabel;
    }

    return `${cutOff} ng/mL`;
};

const TestSubstancesTable: React.FC<TestSubstancesTableProps> = ({
    tests,
    dark,
    isRtl,
    size = 'small',
    stickyHeader = false,
    maxHeight,
    emptyMessage,
}) => {
    const { t } = useTranslation();
    const rows = Array.isArray(tests) ? tests : [];

    const headerBg = dark ? '#0f172a' : '#f8fafc';
    const headerColor = dark ? '#f1f5f9' : '#334155';
    const textPrimary = dark ? '#f1f5f9' : '#1e293b';
    const textMuted = dark ? '#94a3b8' : '#64748b';
    const borderColor = dark ? 'rgba(255,255,255,0.08)' : 'rgba(0,0,0,0.08)';
    const startAlign = isRtl ? 'right' : 'left';
    const endAlign = isRtl ? 'left' : 'right';

    return (
        <TableContainer
            component={Paper}
            variant="outlined"
            sx={{
                borderRadius: size === 'medium' ? 2 : 1.5,
                backgroundColor: dark ? 'rgba(15, 23, 42, 0.4)' : '#ffffff',
                borderColor,
                maxHeight,
                overflowY: maxHeight ? 'auto' : undefined,
                overflowX: 'auto',
                direction: isRtl ? 'rtl' : 'ltr',
            }}
        >
            <Table size={size} stickyHeader={stickyHeader}>
                <TableHead>
                    <TableRow>
                        <TableCell
                            align={startAlign}
                            sx={{
                                backgroundColor: headerBg,
                                color: headerColor,
                                fontWeight: 700,
                                whiteSpace: 'nowrap',
                            }}
                        >
                            {t('tests.drugCode') || 'Code'}
                        </TableCell>
                        <TableCell
                            align={startAlign}
                            sx={{
                                backgroundColor: headerBg,
                                color: headerColor,
                                fontWeight: 700,
                                whiteSpace: 'nowrap',
                            }}
                        >
                            {t('tests.drugName') || 'Drug Name'}
                        </TableCell>
                        <TableCell
                            align={endAlign}
                            sx={{
                                backgroundColor: headerBg,
                                color: headerColor,
                                fontWeight: 700,
                                whiteSpace: 'nowrap',
                            }}
                        >
                            {t('tests.cutoff') || 'Cutoff Value'}
                        </TableCell>
                        <TableCell
                            align={endAlign}
                            sx={{
                                backgroundColor: headerBg,
                                color: headerColor,
                                fontWeight: 700,
                                whiteSpace: 'nowrap',
                            }}
                        >
                            {t('tests.softwareResult') || 'Software Result'}
                        </TableCell>
                        <TableCell
                            align={endAlign}
                            sx={{
                                backgroundColor: headerBg,
                                color: headerColor,
                                fontWeight: 700,
                                whiteSpace: 'nowrap',
                            }}
                        >
                            {t('tests.visualResult') || 'Visual Result'}
                        </TableCell>
                    </TableRow>
                </TableHead>
                <TableBody>
                    {rows.length > 0 ? (
                        rows.map((row) => {
                            const code = row.drugCode || row.substance || '-';
                            const hasDrugName = Boolean(row.drugName && row.drugName.trim() !== '');
                            const hasCutOff = row.cutOff !== null && row.cutOff !== undefined;

                            return (
                                <TableRow
                                    key={row.id}
                                    sx={{ '&:last-child td, &:last-child th': { border: 0 } }}
                                >
                                    <TableCell
                                        component="th"
                                        scope="row"
                                        align={startAlign}
                                        sx={{ whiteSpace: 'nowrap' }}
                                    >
                                        <Box
                                            component="span"
                                            sx={{
                                                display: 'inline-block',
                                                px: 1,
                                                py: 0.25,
                                                borderRadius: 1,
                                                fontFamily: 'monospace',
                                                fontSize: '0.8rem',
                                                fontWeight: 700,
                                                letterSpacing: '0.02em',
                                                backgroundColor: dark
                                                    ? 'rgba(56, 189, 248, 0.14)'
                                                    : 'rgba(14, 165, 233, 0.1)',
                                                color: dark ? '#7dd3fc' : '#0369a1',
                                            }}
                                        >
                                            {code}
                                        </Box>
                                    </TableCell>
                                    <TableCell
                                        align={startAlign}
                                        sx={{
                                            color: hasDrugName ? textPrimary : textMuted,
                                            fontWeight: hasDrugName ? 500 : 400,
                                        }}
                                    >
                                        {hasDrugName ? row.drugName : '—'}
                                    </TableCell>
                                    <TableCell
                                        align={endAlign}
                                        sx={{
                                            color: hasCutOff ? textPrimary : textMuted,
                                            whiteSpace: 'nowrap',
                                            fontVariantNumeric: 'tabular-nums',
                                        }}
                                    >
                                        {hasCutOff ? (
                                            <Box component="span" sx={{ direction: 'ltr', unicodeBidi: 'isolate' }}>
                                                <Typography
                                                    component="span"
                                                    variant="body2"
                                                    sx={{ fontWeight: 600, color: textPrimary }}
                                                >
                                                    {row.cutOff}
                                                </Typography>{' '}
                                                <Typography
                                                    component="span"
                                                    variant="caption"
                                                    sx={{ color: textMuted }}
                                                >
                                                    ng/mL
                                                </Typography>
                                            </Box>
                                        ) : (
                                            <Typography
                                                component="span"
                                                variant="caption"
                                                sx={{
                                                    color: textMuted,
                                                    fontStyle: 'italic',
                                                }}
                                            >
                                                {t('tests.notConfigured') || 'Not configured'}
                                            </Typography>
                                        )}
                                    </TableCell>
                                    <TableCell
                                        align={endAlign}
                                        sx={{ color: textPrimary, whiteSpace: 'nowrap' }}
                                    >
                                        {row.softwareResult || '-'}
                                    </TableCell>
                                    <TableCell
                                        align={endAlign}
                                        sx={{ color: textPrimary, whiteSpace: 'nowrap' }}
                                    >
                                        {row.visualResult || '-'}
                                    </TableCell>
                                </TableRow>
                            );
                        })
                    ) : (
                        <TableRow>
                            <TableCell
                                colSpan={5}
                                align="center"
                                sx={{ color: 'text.secondary', py: size === 'medium' ? 3 : 4 }}
                            >
                                {emptyMessage ||
                                    t('notifications.review.noSubstances') ||
                                    'No substance test rows recorded for this sample.'}
                            </TableCell>
                        </TableRow>
                    )}
                </TableBody>
            </Table>
        </TableContainer>
    );
};

export default TestSubstancesTable;
