import React, { useMemo, useState } from 'react';
import { Head, usePage } from '@inertiajs/react';
import AdminLayout from '@/Layouts/Admin/AdminLayout';
import { Container } from 'typedi';
import 'reflect-metadata';
import { z } from 'zod';
import { FormProvider, useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import {
    Alert,
    Box,
    Button,
    Chip,
    CircularProgress,
    Dialog,
    DialogActions,
    DialogContent,
    DialogTitle,
    IconButton,
    InputAdornment,
    Paper,
    Stack,
    Table,
    TableBody,
    TableCell,
    TableContainer,
    TableHead,
    TableRow,
    TextField,
    Tooltip,
    Typography,
} from '@mui/material';
import AddIcon from '@mui/icons-material/Add';
import EditIcon from '@mui/icons-material/Edit';
import DeleteOutlineIcon from '@mui/icons-material/DeleteOutline';
import RefreshIcon from '@mui/icons-material/Refresh';
import SearchIcon from '@mui/icons-material/Search';
import MedicationIcon from '@mui/icons-material/Medication';
import WarningAmberIcon from '@mui/icons-material/WarningAmber';
import { useTranslation } from 'react-i18next';
import { useAppSelector } from '@/Redux/Store/hook';
import useSnackbarHook from '@/Hooks/SnackbarHook';
import CustomSnackbar from '@/Components/Snackbar/CustomSnackbar';
import ValidatedInput from '@/Components/ValidatedComponents/ValidatedInput';
import { DrugConfiguration } from '@/models/drug/DrugConfiguration';
import DrugConfigurationService from '@/Services/DrugConfigurationService/DrugConfigurationService';

interface DrugConfigurationListProps {
    drugs: DrugConfiguration[];
}

const DrugConfigurationList: React.FC<DrugConfigurationListProps> = ({ drugs: initialDrugs }) => {
    const { t, i18n } = useTranslation();
    const pageProps = usePage().props as any;
    const dark = useAppSelector((state) => state.theme.dark);
    const direction = useAppSelector((state) => state.languages.direction);
    const currentReduxLang = useAppSelector((state) => state.languages.language);
    const isRtl =
        pageProps?.lang === 'ar' ||
        direction === 'rtl' ||
        currentReduxLang === 'ar' ||
        (i18n.language && i18n.language.startsWith('ar'));

    const drugService = Container.get(DrugConfigurationService);

    const [drugs, setDrugs] = useState<DrugConfiguration[]>(Array.isArray(initialDrugs) ? initialDrugs : []);
    const [searchQuery, setSearchQuery] = useState('');
    const [loadingList, setLoadingList] = useState(false);

    // Add / Edit Dialog State
    const [formOpen, setFormOpen] = useState(false);
    const [editingDrug, setEditingDrug] = useState<DrugConfiguration | null>(null);
    const [saving, setSaving] = useState(false);

    // Delete Dialog State
    const [deletingDrug, setDeletingDrug] = useState<DrugConfiguration | null>(null);
    const [deleting, setDeleting] = useState(false);

    const { snackbar, setSnackbar, handleClose: handleCloseSnackbar } = useSnackbarHook({
        open: false,
        message: '',
        severity: 'success',
    });

    const drugSchema = useMemo(
        () =>
            z.object({
                name: z
                    .string()
                    .trim()
                    .min(1, { message: t('drugConfig.validationNameRequired') || 'Drug Name is required.' })
                    .max(150),
                code: z
                    .string()
                    .trim()
                    .min(1, { message: t('drugConfig.validationCodeRequired') || 'Drug Code is required.' })
                    .max(50),
                cutOff: z
                    .string()
                    .optional()
                    .refine(
                        (val) => {
                            if (val === undefined || val === null || val.trim() === '') {
                                return true;
                            }
                            return /^\d+$/.test(val.trim());
                        },
                        {
                            message:
                                t('drugConfig.validationCutOffInvalid') ||
                                'Cut-Off must be a valid non-negative whole number.',
                        }
                    ),
            }),
        [t]
    );

    type DrugFormValues = z.infer<typeof drugSchema>;

    const methods = useForm<DrugFormValues>({
        mode: 'onBlur',
        reValidateMode: 'onChange',
        resolver: zodResolver(drugSchema),
        defaultValues: {
            name: '',
            code: '',
            cutOff: '',
        },
    });

    const filteredDrugs = useMemo(() => {
        const q = searchQuery.trim().toLowerCase();
        if (!q) return drugs;

        return drugs.filter(
            (drug) =>
                drug.code.toLowerCase().includes(q) ||
                drug.name.toLowerCase().includes(q)
        );
    }, [drugs, searchQuery]);

    const refreshList = async () => {
        setLoadingList(true);
        try {
            const response = await drugService.fetchAll();
            if (response.data?.status && Array.isArray(response.data.data)) {
                setDrugs(response.data.data);
            }
        } catch {
            setSnackbar({
                open: true,
                message: t('drugConfig.loadFailed') || 'Failed to load drug configurations.',
                severity: 'error',
            });
        } finally {
            setLoadingList(false);
        }
    };

    const openAddDialog = () => {
        setEditingDrug(null);
        methods.reset({
            name: '',
            code: '',
            cutOff: '',
        });
        setFormOpen(true);
    };

    const openEditDialog = (drug: DrugConfiguration) => {
        setEditingDrug(drug);
        methods.reset({
            name: drug.name,
            code: drug.code,
            cutOff: drug.cutOff !== null && drug.cutOff !== undefined ? String(drug.cutOff) : '',
        });
        setFormOpen(true);
    };

    const closeFormDialog = () => {
        if (saving) return;
        setFormOpen(false);
        setEditingDrug(null);
        methods.clearErrors();
    };

    const onSubmit = async (values: DrugFormValues) => {
        const trimmedCutOff = (values.cutOff ?? '').trim();
        const payload = {
            name: values.name.trim(),
            code: values.code.trim().toUpperCase(),
            cut_off: trimmedCutOff === '' ? null : Number.parseInt(trimmedCutOff, 10),
        };

        setSaving(true);
        try {
            if (editingDrug) {
                const res = await drugService.update(editingDrug.id, payload);
                if (res.data?.drug) {
                    const updated = res.data.drug;
                    setDrugs((prev) =>
                        prev
                            .map((item) => (item.id === updated.id ? updated : item))
                            .sort((a, b) => a.code.localeCompare(b.code) || a.name.localeCompare(b.name))
                    );
                } else {
                    await refreshList();
                }

                setSnackbar({
                    open: true,
                    message: t('drugConfig.updatedSuccess') || 'Drug configuration updated successfully.',
                    severity: 'success',
                });
            } else {
                const res = await drugService.create(payload);
                if (res.data?.drug) {
                    const created = res.data.drug;
                    setDrugs((prev) =>
                        [...prev, created].sort(
                            (a, b) => a.code.localeCompare(b.code) || a.name.localeCompare(b.name)
                        )
                    );
                } else {
                    await refreshList();
                }

                setSnackbar({
                    open: true,
                    message: t('drugConfig.createdSuccess') || 'Drug configuration created successfully.',
                    severity: 'success',
                });
            }

            setFormOpen(false);
            setEditingDrug(null);
        } catch (err: any) {
            const serverErrors = err?.response?.data?.errors;
            if (serverErrors && typeof serverErrors === 'object') {
                if (Array.isArray(serverErrors.name) && serverErrors.name[0]) {
                    methods.setError('name', { type: 'server', message: serverErrors.name[0] });
                }
                if (Array.isArray(serverErrors.code) && serverErrors.code[0]) {
                    methods.setError('code', { type: 'server', message: serverErrors.code[0] });
                }
                if (Array.isArray(serverErrors.cut_off) && serverErrors.cut_off[0]) {
                    methods.setError('cutOff', { type: 'server', message: serverErrors.cut_off[0] });
                }
            }

            const message =
                err?.response?.data?.message ||
                t('drugConfig.saveFailed') ||
                'Failed to save drug configuration.';

            setSnackbar({
                open: true,
                message,
                severity: 'error',
            });
        } finally {
            setSaving(false);
        }
    };

    const confirmDelete = async () => {
        if (!deletingDrug) return;
        setDeleting(true);

        try {
            await drugService.remove(deletingDrug.id);
            setDrugs((prev) => prev.filter((item) => item.id !== deletingDrug.id));
            setDeletingDrug(null);
            setSnackbar({
                open: true,
                message: t('drugConfig.deletedSuccess') || 'Drug configuration deleted successfully.',
                severity: 'success',
            });
        } catch (err: any) {
            setSnackbar({
                open: true,
                message:
                    err?.response?.data?.message ||
                    t('drugConfig.deleteFailed') ||
                    'Failed to delete drug configuration.',
                severity: 'error',
            });
        } finally {
            setDeleting(false);
        }
    };

    const cardBg = dark ? 'var(--clr-bg-content-dark, #1e293b)' : '#ffffff';
    const cardBorder = dark ? 'rgba(255,255,255,0.1)' : 'rgba(0,0,0,0.08)';
    const headerBg = dark ? '#0f172a' : '#f8fafc';
    const headerColor = dark ? '#f1f5f9' : '#334155';
    const textPrimary = dark ? '#f1f5f9' : '#1e293b';
    const textMuted = dark ? '#94a3b8' : '#64748b';
    const startAlign = isRtl ? 'right' : 'left';
    const endAlign = isRtl ? 'left' : 'right';

    return (
        <AdminLayout>
            <Head title={t('nav.drugConfiguration') || 'Drug Configuration'} />
            <Box
                dir={isRtl ? 'rtl' : 'ltr'}
                sx={{
                    p: { xs: 2, md: 3 },
                    direction: isRtl ? 'rtl' : 'ltr',
                    textAlign: startAlign,
                }}
            >
                {/* Header */}
                <Box
                    sx={{
                        display: 'flex',
                        justifyContent: 'space-between',
                        alignItems: { xs: 'flex-start', sm: 'center' },
                        flexDirection: { xs: 'column', sm: 'row' },
                        gap: 2,
                        mb: 2.5,
                    }}
                >
                    <Box>
                        <Box sx={{ display: 'flex', alignItems: 'center', gap: 1.25, flexWrap: 'wrap' }}>
                            <Typography variant="h4" color="text.primary" sx={{ fontWeight: 800 }}>
                                {t('drugConfig.pageTitle') || 'Drug Configuration'}
                            </Typography>
                            <Chip
                                size="small"
                                color="primary"
                                variant="outlined"
                                label={
                                    t('drugConfig.totalConfigured', { count: drugs.length }) ||
                                    `${drugs.length} configured`
                                }
                                sx={{ fontWeight: 600 }}
                            />
                        </Box>
                        <Typography variant="body2" color="text.secondary" sx={{ mt: 0.5 }}>
                            {t('drugConfig.pageSubtitle') ||
                                'Configure drug names, unique device codes, and Cut-Off thresholds (ng/mL) for this centre.'}
                        </Typography>
                    </Box>

                    <Stack direction="row" spacing={1.25} alignItems="center">
                        <Button
                            variant="outlined"
                            size="small"
                            startIcon={<RefreshIcon />}
                            onClick={refreshList}
                            disabled={loadingList}
                            sx={{ textTransform: 'none', borderRadius: 1.5 }}
                        >
                            {t('common.refresh') || 'Refresh'}
                        </Button>
                        <Button
                            variant="contained"
                            size="small"
                            startIcon={<AddIcon />}
                            onClick={openAddDialog}
                            sx={{ textTransform: 'none', borderRadius: 1.5, fontWeight: 600 }}
                        >
                            {t('drugConfig.addDrug') || 'Add Drug'}
                        </Button>
                    </Stack>
                </Box>

                {/* Snapshot Notice */}
                <Alert severity="info" variant="outlined" sx={{ mb: 2.5, borderRadius: 2 }}>
                    {t('drugConfig.snapshotNotice') ||
                        'Changes apply only to newly ingested device tests. Previously recorded historical test snapshots are never modified.'}
                </Alert>

                {/* Search Toolbar */}
                <Paper
                    variant="outlined"
                    sx={{
                        p: 2,
                        mb: 2.5,
                        borderRadius: 2,
                        backgroundColor: cardBg,
                        borderColor: cardBorder,
                    }}
                >
                    <TextField
                        size="small"
                        fullWidth
                        value={searchQuery}
                        onChange={(e) => setSearchQuery(e.target.value)}
                        placeholder={
                            t('drugConfig.searchPlaceholder') || 'Search by drug code or name...'
                        }
                        InputProps={{
                            startAdornment: (
                                <InputAdornment position="start">
                                    <SearchIcon fontSize="small" color="action" />
                                </InputAdornment>
                            ),
                        }}
                    />
                </Paper>

                {/* Table */}
                <TableContainer
                    component={Paper}
                    variant="outlined"
                    sx={{
                        borderRadius: 2,
                        backgroundColor: cardBg,
                        borderColor: cardBorder,
                    }}
                >
                    <Table size="medium">
                        <TableHead>
                            <TableRow>
                                <TableCell
                                    align={startAlign}
                                    sx={{ backgroundColor: headerBg, color: headerColor, fontWeight: 700 }}
                                >
                                    {t('drugConfig.colCode') || 'Drug Code'}
                                </TableCell>
                                <TableCell
                                    align={startAlign}
                                    sx={{ backgroundColor: headerBg, color: headerColor, fontWeight: 700 }}
                                >
                                    {t('drugConfig.colName') || 'Drug Name'}
                                </TableCell>
                                <TableCell
                                    align={endAlign}
                                    sx={{ backgroundColor: headerBg, color: headerColor, fontWeight: 700 }}
                                >
                                    {t('drugConfig.colCutOff') || 'Cut-Off (ng/mL)'}
                                </TableCell>
                                <TableCell
                                    align={endAlign}
                                    sx={{ backgroundColor: headerBg, color: headerColor, fontWeight: 700 }}
                                >
                                    {t('drugConfig.colUpdatedAt') || 'Last Updated'}
                                </TableCell>
                                <TableCell
                                    align={endAlign}
                                    sx={{ backgroundColor: headerBg, color: headerColor, fontWeight: 700 }}
                                >
                                    {t('drugConfig.colActions') || 'Actions'}
                                </TableCell>
                            </TableRow>
                        </TableHead>
                        <TableBody>
                            {loadingList ? (
                                <TableRow>
                                    <TableCell colSpan={5} align="center" sx={{ py: 5 }}>
                                        <CircularProgress size={28} />
                                    </TableCell>
                                </TableRow>
                            ) : filteredDrugs.length > 0 ? (
                                filteredDrugs.map((drug) => {
                                    const hasCutOff = drug.cutOff !== null && drug.cutOff !== undefined;

                                    return (
                                        <TableRow
                                            key={drug.id}
                                            hover
                                            sx={{ '&:last-child td, &:last-child th': { border: 0 } }}
                                        >
                                            <TableCell align={startAlign} sx={{ whiteSpace: 'nowrap' }}>
                                                <Box
                                                    component="span"
                                                    sx={{
                                                        display: 'inline-block',
                                                        px: 1.25,
                                                        py: 0.35,
                                                        borderRadius: 1,
                                                        fontFamily: 'monospace',
                                                        fontSize: '0.82rem',
                                                        fontWeight: 700,
                                                        letterSpacing: '0.03em',
                                                        backgroundColor: dark
                                                            ? 'rgba(56, 189, 248, 0.14)'
                                                            : 'rgba(14, 165, 233, 0.1)',
                                                        color: dark ? '#7dd3fc' : '#0369a1',
                                                    }}
                                                >
                                                    {drug.code}
                                                </Box>
                                            </TableCell>
                                            <TableCell
                                                align={startAlign}
                                                sx={{ color: textPrimary, fontWeight: 500 }}
                                            >
                                                {drug.name}
                                            </TableCell>
                                            <TableCell
                                                align={endAlign}
                                                sx={{
                                                    whiteSpace: 'nowrap',
                                                    fontVariantNumeric: 'tabular-nums',
                                                }}
                                            >
                                                {hasCutOff ? (
                                                    <Box
                                                        component="span"
                                                        sx={{ direction: 'ltr', unicodeBidi: 'isolate' }}
                                                    >
                                                        <Typography
                                                            component="span"
                                                            variant="body2"
                                                            sx={{ fontWeight: 600, color: textPrimary }}
                                                        >
                                                            {drug.cutOff}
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
                                                        sx={{ color: textMuted, fontStyle: 'italic' }}
                                                    >
                                                        {t('drugConfig.notConfigured') || 'Not configured'}
                                                    </Typography>
                                                )}
                                            </TableCell>
                                            <TableCell
                                                align={endAlign}
                                                sx={{ color: textMuted, whiteSpace: 'nowrap' }}
                                            >
                                                {drug.updatedAt || drug.createdAt || '—'}
                                            </TableCell>
                                            <TableCell align={endAlign} sx={{ whiteSpace: 'nowrap' }}>
                                                <Tooltip title={t('drugConfig.editDrug') || 'Edit Drug'}>
                                                    <IconButton
                                                        size="small"
                                                        color="primary"
                                                        onClick={() => openEditDialog(drug)}
                                                    >
                                                        <EditIcon fontSize="small" />
                                                    </IconButton>
                                                </Tooltip>
                                                <Tooltip title={t('drugConfig.deleteDrug') || 'Delete Drug'}>
                                                    <IconButton
                                                        size="small"
                                                        color="error"
                                                        onClick={() => setDeletingDrug(drug)}
                                                    >
                                                        <DeleteOutlineIcon fontSize="small" />
                                                    </IconButton>
                                                </Tooltip>
                                            </TableCell>
                                        </TableRow>
                                    );
                                })
                            ) : drugs.length === 0 ? (
                                <TableRow>
                                    <TableCell colSpan={5} align="center" sx={{ py: 6 }}>
                                        <MedicationIcon
                                            sx={{ fontSize: 44, color: textMuted, mb: 1, opacity: 0.7 }}
                                        />
                                        <Typography variant="subtitle1" color="text.primary" sx={{ fontWeight: 700 }}>
                                            {t('drugConfig.emptyTitle') || 'No drugs configured yet'}
                                        </Typography>
                                        <Typography
                                            variant="body2"
                                            color="text.secondary"
                                            sx={{ maxWidth: 460, mx: 'auto', mt: 0.5, mb: 2 }}
                                        >
                                            {t('drugConfig.emptySubtitle') ||
                                                'Add drug configurations so incoming HealGen device files can be validated and recorded with accurate historical snapshots.'}
                                        </Typography>
                                        <Button
                                            variant="contained"
                                            size="small"
                                            startIcon={<AddIcon />}
                                            onClick={openAddDialog}
                                            sx={{ textTransform: 'none', borderRadius: 1.5 }}
                                        >
                                            {t('drugConfig.addDrug') || 'Add Drug'}
                                        </Button>
                                    </TableCell>
                                </TableRow>
                            ) : (
                                <TableRow>
                                    <TableCell colSpan={5} align="center" sx={{ py: 4, color: textMuted }}>
                                        {t('drugConfig.noSearchMatches') ||
                                            'No configured drugs match your search.'}
                                    </TableCell>
                                </TableRow>
                            )}
                        </TableBody>
                    </Table>
                </TableContainer>

                {/* Add / Edit Drug Dialog */}
                <Dialog
                    open={formOpen}
                    onClose={closeFormDialog}
                    fullWidth
                    maxWidth="sm"
                    PaperProps={{
                        sx: {
                            borderRadius: 2.5,
                            direction: isRtl ? 'rtl' : 'ltr',
                        },
                    }}
                >
                    <DialogTitle sx={{ fontWeight: 700 }}>
                        {editingDrug
                            ? t('drugConfig.editDrug') || 'Edit Drug'
                            : t('drugConfig.addDrug') || 'Add Drug'}
                    </DialogTitle>
                    <FormProvider {...methods}>
                        <Box
                            component="form"
                            noValidate
                            onSubmit={methods.handleSubmit(onSubmit)}
                        >
                            <DialogContent dividers>
                                <Stack spacing={2}>
                                    <ValidatedInput
                                        controlName="name"
                                        name="name"
                                        id="drug-name"
                                        label={t('drugConfig.fieldName') || 'Drug Name'}
                                        placeholder={
                                            t('drugConfig.fieldNamePlaceholder') || 'e.g. Amphetamine'
                                        }
                                        control={methods.control as any}
                                    />

                                    <ValidatedInput
                                        controlName="code"
                                        name="code"
                                        id="drug-code"
                                        label={t('drugConfig.fieldCode') || 'Drug Code'}
                                        placeholder={
                                            t('drugConfig.fieldCodePlaceholder') || 'e.g. AMP'
                                        }
                                        control={methods.control as any}
                                    />

                                    <Box>
                                        <ValidatedInput
                                            controlName="cutOff"
                                            name="cutOff"
                                            id="drug-cutoff"
                                            label={t('drugConfig.fieldCutOff') || 'Cut-Off (ng/mL)'}
                                            placeholder={
                                                t('drugConfig.fieldCutOffPlaceholder') ||
                                                'Optional (leave blank if not yet confirmed)'
                                            }
                                            control={methods.control as any}
                                            required={false}
                                            adornment="ng/mL"
                                            adornmentDirection="end"
                                        />
                                        <Typography
                                            variant="caption"
                                            color="text.secondary"
                                            sx={{ display: 'block', px: 1 }}
                                        >
                                            {t('drugConfig.fieldCutOffHelper') ||
                                                'Leave empty if the Cut-Off value has not yet been confirmed. Must be a non-negative whole number.'}
                                        </Typography>
                                    </Box>
                                </Stack>
                            </DialogContent>
                            <DialogActions sx={{ px: 3, py: 2 }}>
                                <Button
                                    onClick={closeFormDialog}
                                    disabled={saving}
                                    sx={{ textTransform: 'none' }}
                                >
                                    {t('common.cancel') || 'Cancel'}
                                </Button>
                                <Button
                                    type="submit"
                                    variant="contained"
                                    disabled={saving}
                                    sx={{ textTransform: 'none', fontWeight: 600 }}
                                >
                                    {saving
                                        ? t('common.saving') || 'Saving...'
                                        : t('common.save') || 'Save'}
                                </Button>
                            </DialogActions>
                        </Box>
                    </FormProvider>
                </Dialog>

                {/* Delete Confirmation Dialog */}
                <Dialog
                    open={Boolean(deletingDrug)}
                    onClose={() => !deleting && setDeletingDrug(null)}
                    fullWidth
                    maxWidth="xs"
                    PaperProps={{
                        sx: {
                            borderRadius: 2.5,
                            direction: isRtl ? 'rtl' : 'ltr',
                        },
                    }}
                >
                    <DialogTitle sx={{ display: 'flex', alignItems: 'center', gap: 1, fontWeight: 700 }}>
                        <WarningAmberIcon color="error" />
                        {t('drugConfig.deleteConfirmTitle') || 'Delete Drug Configuration'}
                    </DialogTitle>
                    <DialogContent dividers>
                        <Typography variant="body1" color="text.primary" sx={{ mb: 1.5, fontWeight: 600 }}>
                            {deletingDrug
                                ? t('drugConfig.deleteConfirmBody', {
                                      name: deletingDrug.name,
                                      code: deletingDrug.code,
                                  }) || `Are you sure you want to delete ${deletingDrug.name} (${deletingDrug.code})?`
                                : ''}
                        </Typography>
                        <Alert severity="warning" variant="outlined">
                            {deletingDrug
                                ? t('drugConfig.deleteWarning', { code: deletingDrug.code }) ||
                                  `Historical patient test records will retain their original snapshots. Future device files containing code ${deletingDrug.code} will be rejected until reconfigured.`
                                : ''}
                        </Alert>
                    </DialogContent>
                    <DialogActions sx={{ px: 3, py: 2 }}>
                        <Button
                            onClick={() => setDeletingDrug(null)}
                            disabled={deleting}
                            sx={{ textTransform: 'none' }}
                        >
                            {t('common.cancel') || 'Cancel'}
                        </Button>
                        <Button
                            variant="contained"
                            color="error"
                            onClick={confirmDelete}
                            disabled={deleting}
                            sx={{ textTransform: 'none', fontWeight: 600 }}
                        >
                            {deleting
                                ? t('common.deleting') || 'Deleting...'
                                : t('drugConfig.deleteDrug') || 'Delete Drug'}
                        </Button>
                    </DialogActions>
                </Dialog>

                <CustomSnackbar
                    open={snackbar.open}
                    message={snackbar.message}
                    onClose={handleCloseSnackbar}
                    severity={snackbar.severity}
                />
            </Box>
        </AdminLayout>
    );
};

export default DrugConfigurationList;
