import React, { useEffect, useRef, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Container as ServiceContainer } from 'typedi';
import 'reflect-metadata';
import axios from 'axios';
import {
    Alert,
    AlertTitle,
    Box,
    Button,
    Card,
    CardContent,
    Chip,
    CircularProgress,
    Dialog,
    DialogActions,
    DialogContent,
    DialogTitle,
    Divider,
    IconButton,
    Paper,
    Stack,
    Table,
    TableBody,
    TableCell,
    TableContainer,
    TableHead,
    TableRow,
    Tooltip,
    Typography,
} from '@mui/material';
import ArrowBackIcon from '@mui/icons-material/ArrowBack';
import CheckCircleIcon from '@mui/icons-material/CheckCircle';
import CancelIcon from '@mui/icons-material/Cancel';
import SendIcon from '@mui/icons-material/Send';
import ReplayIcon from '@mui/icons-material/Replay';
import DownloadIcon from '@mui/icons-material/Download';
import CloudUploadIcon from '@mui/icons-material/CloudUpload';
import PictureAsPdfIcon from '@mui/icons-material/PictureAsPdf';
import ImageIcon from '@mui/icons-material/Image';
import DeleteOutlineIcon from '@mui/icons-material/DeleteOutline';
import VisibilityIcon from '@mui/icons-material/Visibility';
import TableChartIcon from '@mui/icons-material/TableChart';
import WarningAmberIcon from '@mui/icons-material/WarningAmber';
import NotificationsActiveIcon from '@mui/icons-material/NotificationsActive';
import InfoOutlinedIcon from '@mui/icons-material/InfoOutlined';
import AdminLayout from '@/Layouts/Admin/AdminLayout';
import PatientHeader from '@/models/patient/PatientHeader';
import { NotificationItem } from '@/models/Notification/Notification';
import NotificationPriorityBadge from '@/Components/Notifications/NotificationPriorityBadge';
import DocumentViewerModal from '@/Components/DocumentViewer/DocumentViewerModal';
import { DocumentItem } from '@/Components/DocumentViewer/Interfaces/DocumentViewerTypes';
import TestWorkflowTimeline from '@/Components/Timeline/TestWorkflowTimeline';
import TestHistoryTimeline from '@/Components/Timeline/TestHistoryTimeline';
import DelayFlagChip from '@/Components/Timeline/DelayFlagChip';
import ExpertConfirmDialog from '@/Components/Review/ExpertConfirmDialog';
import ExpertRejectDialog from '@/Components/Review/ExpertRejectDialog';
import InspectorForwardDialog from '@/Components/Review/InspectorForwardDialog';
import InspectorRetestDialog from '@/Components/Review/InspectorRetestDialog';
import CustomSnackbar from '@/Components/Snackbar/CustomSnackbar';
import useSnackbarHook from '@/Hooks/SnackbarHook';
import SupervisorService from '@/Services/SupervisorService/SupervisorService';
import InspectorService from '@/Services/InspectorService/InspectorService';
import { useAppDispatch, useAppSelector } from '@/Redux/Store/hook';
import {
    setUnreadCount,
    updateNotificationItem,
} from '@/Redux/Reducers/NotificationSlice/NotificationSlice';
import { exportTestDetailsToExcel, exportTestDetailsToPdf } from '@/Utils/TestDetailsExportHelper';
import {
    isPdfIngestedTest,
    resolveDocumentViewerMode,
} from '@/Utils/IngestionSourceHelper';
import { useTranslation } from 'react-i18next';

export interface NotificationAvailableActions {
    canInspectorForward: boolean;
    canInspectorRetest: boolean;
    canExpertConfirm: boolean;
    canExpertReject: boolean;
    canExpertReview: boolean;
    canManageAttachment: boolean;
}

export type NotificationReviewTestState =
    | 'actionable'
    | 'already_decided'
    | 'read_only'
    | 'unavailable';

interface NotificationReviewProps {
    notification: NotificationItem;
    patient: PatientHeader | null;
    testState: NotificationReviewTestState;
    availableActions: NotificationAvailableActions;
    unreadCount: number;
}

const statusColorMap: Record<
    string,
    'default' | 'primary' | 'secondary' | 'error' | 'info' | 'success' | 'warning'
> = {
    Imported: 'info',
    'Awaiting Inspection': 'warning',
    'Inspector Accepted': 'primary',
    'Inspector Rejected': 'error',
    'Awaiting Supervisor': 'secondary',
    Confirmed: 'success',
    'Supervisor Rejected': 'error',
    Failed: 'error',
    Blocked: 'error',
    SentToHIS: 'success',
    FailedToSend: 'error',
};

const NotificationReview: React.FC<NotificationReviewProps> = ({
    notification,
    patient: initialPatient,
    testState,
    availableActions,
    unreadCount,
}) => {
    const { t, i18n } = useTranslation();
    const dispatch = useAppDispatch();
    const pageProps = usePage().props as any;
    const dark = useAppSelector((state) => state.theme.dark);
    const direction = useAppSelector((state) => state.languages.direction);
    const currentReduxLang = useAppSelector((state) => state.languages.language);

    const isRtl =
        pageProps?.lang === 'ar' ||
        direction === 'rtl' ||
        currentReduxLang === 'ar' ||
        (i18n.language && i18n.language.startsWith('ar')) ||
        (typeof window !== 'undefined' &&
            (window.location.pathname.startsWith('/ar/') ||
                window.location.pathname === '/ar' ||
                document.documentElement.dir === 'rtl' ||
                document.documentElement.lang === 'ar'));
    const activeLang: 'en' | 'ar' = isRtl ? 'ar' : 'en';

    const currentUser = pageProps?.auth?.user || pageProps?.user;
    const userRole = String(currentUser?.role || '').toLowerCase();

    const supervisorService = useRef(ServiceContainer.get(SupervisorService));
    const inspectorService = useRef(ServiceContainer.get(InspectorService));
    const recordedReviewRef = useRef<number | null>(null);

    const [patient, setPatient] = useState<PatientHeader | null>(initialPatient);
    const [actionLoading, setActionLoading] = useState(false);

    // Decision dialogs
    const [expertConfirmOpen, setExpertConfirmOpen] = useState(false);
    const [expertRejectOpen, setExpertRejectOpen] = useState(false);
    const [inspectorForwardOpen, setInspectorForwardOpen] = useState(false);
    const [inspectorRetestOpen, setInspectorRetestOpen] = useState(false);

    // Attachment viewer & Employee upload state
    const [attachment, setAttachment] = useState(initialPatient?.attachment || null);
    const [uploading, setUploading] = useState(false);
    const [viewerOpen, setViewerOpen] = useState(false);
    const [stagedDocument, setStagedDocument] = useState<DocumentItem | null>(null);
    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);
    const fileInputRef = useRef<HTMLInputElement>(null);

    const { snackbar, setSnackbar, handleClose: handleCloseSnackbar } = useSnackbarHook({
        open: false,
        message: '',
        severity: 'info',
    });

    // Keep local patient & attachment in sync when Inertia reloads props
    useEffect(() => {
        setPatient(initialPatient);
        setAttachment(initialPatient?.attachment || null);
    }, [initialPatient]);

    // Immediately sync Redux bell badge & drawer item after server-side mark-as-read
    useEffect(() => {
        dispatch(setUnreadCount(unreadCount));
        dispatch(updateNotificationItem(notification));
    }, [dispatch, notification, unreadCount]);

    // Record deduplicated EXPERT_REVIEW audit entry for eligible Expert/Admin users
    // without altering test status or creating Inspector actions
    useEffect(() => {
        if (!patient || !availableActions.canExpertReview) {
            return;
        }
        if (recordedReviewRef.current === patient.id) {
            return;
        }

        recordedReviewRef.current = patient.id;
        supervisorService.current
            .recordReview(patient.id)
            .then((res) => {
                const updatedTest = res.data?.data?.test;
                if (updatedTest) {
                    setPatient(updatedTest);
                }
            })
            .catch(() => {
                // Non-blocking audit record failure should never obstruct viewing
            });
    }, [patient?.id, availableActions.canExpertReview]);

    const resolveLocalizedText = (
        key: string | undefined,
        params: Record<string, string | number> | undefined,
        fallback: string
    ): string => {
        if (!key) return fallback;
        const translated = t(key, { ...(params || {}), defaultValue: fallback });
        return typeof translated === 'string' && translated !== key ? translated : fallback;
    };

    const notificationTitle = resolveLocalizedText(
        notification.data?.title_key,
        notification.data?.message_params,
        notification.title
    );

    const notificationMessage = resolveLocalizedText(
        notification.data?.message_key,
        notification.data?.message_params,
        notification.message
    );

    const dashboardBackHref =
        userRole === 'expert'
            ? `/${activeLang}/supervisor/dashboard`
            : userRole === 'inspector'
                ? `/${activeLang}/inspector/dashboard`
                : `/${activeLang}`;

    const reloadLiveReviewState = () => {
        router.reload({
            only: ['patient', 'testState', 'availableActions', 'unreadCount'],
        });
    };

    // Expert Confirm (reuses POST /supervisor/tests/{id}/confirm)
    const handleExpertConfirm = async (note?: string) => {
        if (!patient || !availableActions.canExpertConfirm) return;
        setActionLoading(true);
        try {
            const res = await supervisorService.current.confirmTest(patient.id, note);
            if (res.data?.status) {
                if (res.data.data?.test) {
                    setPatient(res.data.data.test);
                }
                setExpertConfirmOpen(false);
                setSnackbar({
                    open: true,
                    message: res.data.message || `Test #${patient.id} confirmed & dispatched to HIS!`,
                    severity: 'success',
                });
                reloadLiveReviewState();
            }
        } catch (err: any) {
            const status = err?.response?.status;
            const errMsg =
                err?.response?.data?.message ||
                t('notifications.review.actionFailed') ||
                'Failed to process decision. Please try again.';
            setSnackbar({ open: true, message: errMsg, severity: 'error' });
            if (status === 409) {
                setExpertConfirmOpen(false);
                reloadLiveReviewState();
            }
        } finally {
            setActionLoading(false);
        }
    };

    // Expert Reject (reuses POST /supervisor/tests/{id}/reject)
    const handleExpertReject = async (reason: string) => {
        if (!patient || !availableActions.canExpertReject) return;
        setActionLoading(true);
        try {
            const res = await supervisorService.current.rejectTest(patient.id, reason);
            if (res.data?.status) {
                if (res.data.data?.test) {
                    setPatient(res.data.data.test);
                }
                setExpertRejectOpen(false);
                setSnackbar({
                    open: true,
                    message: res.data.message || `Test #${patient.id} rejected.`,
                    severity: 'success',
                });
                reloadLiveReviewState();
            }
        } catch (err: any) {
            const status = err?.response?.status;
            const errMsg =
                err?.response?.data?.message ||
                t('notifications.review.actionFailed') ||
                'Failed to reject test. Please try again.';
            setSnackbar({ open: true, message: errMsg, severity: 'error' });
            if (status === 409) {
                setExpertRejectOpen(false);
                reloadLiveReviewState();
            }
        } finally {
            setActionLoading(false);
        }
    };

    // Inspector Forward (reuses POST /inspector/tests/{id}/accept)
    const handleInspectorForward = async () => {
        if (!patient || !availableActions.canInspectorForward) return;
        setActionLoading(true);
        try {
            const res = await inspectorService.current.acceptTest(patient.id);
            if (res.data?.status) {
                if (res.data.data?.test) {
                    setPatient(res.data.data.test);
                }
                setInspectorForwardOpen(false);
                setSnackbar({
                    open: true,
                    message: res.data.message || `Test #${patient.id} forwarded successfully!`,
                    severity: 'success',
                });
                reloadLiveReviewState();
            }
        } catch (err: any) {
            const status = err?.response?.status;
            const errMsg =
                err?.response?.data?.message ||
                t('notifications.review.actionFailed') ||
                'Failed to forward test. Please try again.';
            setSnackbar({ open: true, message: errMsg, severity: 'error' });
            if (status === 409) {
                setInspectorForwardOpen(false);
                reloadLiveReviewState();
            }
        } finally {
            setActionLoading(false);
        }
    };

    // Inspector Retest (reuses POST /inspector/tests/{id}/reject)
    const handleInspectorRetest = async (reason: string) => {
        if (!patient || !availableActions.canInspectorRetest) return;
        setActionLoading(true);
        try {
            const res = await inspectorService.current.rejectTest(patient.id, reason);
            if (res.data?.status) {
                if (res.data.data?.test) {
                    setPatient(res.data.data.test);
                }
                setInspectorRetestOpen(false);
                setSnackbar({
                    open: true,
                    message: res.data.message || `Test #${patient.id} sent for retest.`,
                    severity: 'success',
                });
                reloadLiveReviewState();
            }
        } catch (err: any) {
            const status = err?.response?.status;
            const errMsg =
                err?.response?.data?.message ||
                t('notifications.review.actionFailed') ||
                'Failed to request retest. Please try again.';
            setSnackbar({ open: true, message: errMsg, severity: 'error' });
            if (status === 409) {
                setInspectorRetestOpen(false);
                reloadLiveReviewState();
            }
        } finally {
            setActionLoading(false);
        }
    };

    // Employee Attachment Upload / Replace / Delete (reuses /tests/{id}/file endpoints)
    const canManageAttachment = Boolean(availableActions.canManageAttachment);
    const isPdfIngested = patient ? isPdfIngestedTest(patient) : false;
    const viewerMode = patient ? resolveDocumentViewerMode(userRole, patient) : 'readOnly';

    const executeUpload = async (file: File) => {
        if (!patient || !canManageAttachment) return;

        const formData = new FormData();
        formData.append('file', file);

        setUploading(true);
        setSnackbar({
            open: true,
            message: t('tests.uploading') || 'Uploading document, please wait...',
            severity: 'info',
        });

        try {
            const res = await axios.post(`/tests/${patient.id}/file`, formData, {
                headers: { 'Content-Type': 'multipart/form-data' },
            });
            if (res.data.status) {
                setAttachment(res.data.attachment);
                setStagedDocument(null);
                setViewerOpen(false);
                setSnackbar({
                    open: true,
                    message: t('tests.uploadSuccess') || 'Test file uploaded successfully!',
                    severity: 'success',
                });
                reloadLiveReviewState();
            }
        } catch (err: any) {
            const errorMsg = err.response?.data?.message || 'Failed to upload test file.';
            setSnackbar({ open: true, message: errorMsg, severity: 'error' });
        } finally {
            setUploading(false);
            if (fileInputRef.current) fileInputRef.current.value = '';
        }
    };

    const handleFileChange = (e: React.ChangeEvent<HTMLInputElement>) => {
        if (!canManageAttachment) return;
        const file = e.target.files?.[0];
        if (!file) return;

        const validTypes = [
            'application/pdf',
            'image/jpeg',
            'image/jpg',
            'image/png',
            'image/webp',
            'image/bmp',
        ];
        if (!validTypes.includes(file.type)) {
            setSnackbar({
                open: true,
                message:
                    t('tests.uploadFileTypes') ||
                    'Please upload a PDF or Image file (.pdf, .jpg, .png, .webp).',
                severity: 'error',
            });
            return;
        }
        if (file.size > 20 * 1024 * 1024) {
            setSnackbar({
                open: true,
                message: t('tests.uploadFileSizeExceeded') || 'File size must not exceed 20MB.',
                severity: 'error',
            });
            return;
        }

        const objectUrl = URL.createObjectURL(file);
        setStagedDocument({
            name: file.name,
            url: objectUrl,
            isImage: file.type.startsWith('image/'),
            mimeType: file.type,
            fileObject: file,
        });
        setViewerOpen(true);
        if (fileInputRef.current) fileInputRef.current.value = '';
    };

    const confirmDeleteFile = async () => {
        if (!patient || !canManageAttachment) return;
        setIsDeleting(true);
        try {
            const res = await axios.delete(`/tests/${patient.id}/file`);
            if (res.data.status) {
                setAttachment(null);
                setViewerOpen(false);
                setStagedDocument(null);
                setDeleteModalOpen(false);
                setSnackbar({
                    open: true,
                    message: t('tests.deleteSuccess') || 'Attachment removed successfully.',
                    severity: 'success',
                });
                reloadLiveReviewState();
            }
        } catch (err: any) {
            const errorMsg = err.response?.data?.message || 'Failed to remove attachment.';
            setSnackbar({ open: true, message: errorMsg, severity: 'error' });
        } finally {
            setIsDeleting(false);
        }
    };

    const hasExpertActions = availableActions.canExpertConfirm || availableActions.canExpertReject;
    const hasInspectorActions =
        availableActions.canInspectorForward || availableActions.canInspectorRetest;
    const hasAnyDecisionAction = hasExpertActions || hasInspectorActions;

    const statusColor = patient ? statusColorMap[patient.status] || 'default' : 'default';

    const pageTitle = patient
        ? `${t('notifications.review.pageTitle') || 'Notification Review'} #${patient.id}`
        : t('notifications.review.pageTitle') || 'Notification Review';

    return (
        <AdminLayout>
            <Head title={pageTitle} />
            <Box
                dir={isRtl ? 'rtl' : 'ltr'}
                className="p-4 sm:p-6 max-w-6xl mx-auto"
                sx={{
                    direction: isRtl ? 'rtl' : 'ltr',
                    textAlign: isRtl ? 'right' : 'left',
                }}
            >
                {/* Top Navigation & Export Bar */}
                <Box className="flex flex-wrap items-center justify-between mb-5 gap-3">
                    <Box className="flex items-center flex-wrap gap-2">
                        <Button
                            component={Link}
                            href={dashboardBackHref}
                            variant="outlined"
                            size="small"
                            startIcon={
                                <ArrowBackIcon
                                    sx={{ transform: isRtl ? 'rotate(180deg)' : 'none' }}
                                />
                            }
                            sx={{ textTransform: 'none', borderRadius: 1.5 }}
                        >
                            {t('notifications.review.backToDashboard') || 'Back to Dashboard'}
                        </Button>
                        <Button
                            component={Link}
                            href={`/${activeLang}/tests`}
                            variant="text"
                            size="small"
                            sx={{ textTransform: 'none', borderRadius: 1.5 }}
                        >
                            {t('nav.tests') || 'Clinical Tests'}
                        </Button>
                    </Box>

                    {patient && (
                        <Box className="flex items-center gap-2">
                            <Button
                                variant="outlined"
                                size="small"
                                startIcon={<TableChartIcon sx={{ color: '#10b981' }} />}
                                onClick={() => {
                                    setSnackbar({
                                        open: true,
                                        message:
                                            t('tests.exportExcelStarted') ||
                                            'Exporting test details to Excel...',
                                        severity: 'info',
                                    });
                                    exportTestDetailsToExcel(patient);
                                }}
                                sx={{
                                    textTransform: 'none',
                                    borderRadius: 1.5,
                                    fontWeight: 600,
                                    borderColor: dark ? '#475569' : '#cbd5e1',
                                    color: dark ? '#f8fafc' : '#0f172a',
                                    backgroundColor: dark ? '#1e293b' : '#ffffff',
                                }}
                            >
                                {t('common.exportExcel') || 'Export Excel'}
                            </Button>
                            <Button
                                variant="outlined"
                                size="small"
                                startIcon={<PictureAsPdfIcon sx={{ color: '#ef4444' }} />}
                                onClick={() => {
                                    setSnackbar({
                                        open: true,
                                        message:
                                            t('tests.exportPdfStarted') ||
                                            'Generating PDF summary report...',
                                        severity: 'info',
                                    });
                                    exportTestDetailsToPdf(patient);
                                }}
                                sx={{
                                    textTransform: 'none',
                                    borderRadius: 1.5,
                                    fontWeight: 600,
                                    borderColor: dark ? '#475569' : '#cbd5e1',
                                    color: dark ? '#f8fafc' : '#0f172a',
                                    backgroundColor: dark ? '#1e293b' : '#ffffff',
                                }}
                            >
                                {t('common.exportPdf') || 'Export PDF'}
                            </Button>
                        </Box>
                    )}
                </Box>

                {/* Notification Context Banner */}
                <Paper
                    variant="outlined"
                    sx={{
                        p: 2.5,
                        mb: 3,
                        borderRadius: 2.5,
                        backgroundColor: dark ? 'rgba(0, 168, 107, 0.08)' : 'rgba(42, 62, 177, 0.04)',
                        borderColor: dark ? 'rgba(0, 168, 107, 0.3)' : 'rgba(42, 62, 177, 0.2)',
                    }}
                >
                    <Box className="flex flex-wrap items-start justify-between gap-2">
                        <Box className="flex items-start gap-2.5 min-w-0">
                            <NotificationsActiveIcon color="primary" sx={{ mt: 0.25 }} />
                            <Box>
                                <Box className="flex items-center flex-wrap gap-1.5 mb-0.5">
                                    <Typography variant="subtitle1" fontWeight={700} color="text.primary">
                                        {notificationTitle}
                                    </Typography>
                                    <NotificationPriorityBadge priority={notification.priority} />
                                    <Chip
                                        size="small"
                                        variant="outlined"
                                        label={
                                            t(`notifications.categories.${notification.category.toLowerCase()}`, {
                                                defaultValue: notification.category,
                                            }) || notification.category
                                        }
                                        sx={{ height: 20, fontSize: '0.7rem', textTransform: 'uppercase' }}
                                    />
                                </Box>
                                <Typography variant="body2" color="text.secondary">
                                    {notificationMessage}
                                </Typography>
                            </Box>
                        </Box>
                        {notification.created_at && (
                            <Typography variant="caption" color="text.secondary" className="shrink-0">
                                {new Date(notification.created_at).toLocaleString(
                                    activeLang === 'ar' ? 'ar' : undefined
                                )}
                            </Typography>
                        )}
                    </Box>
                </Paper>

                {/* Unavailable / Deleted Test State */}
                {testState === 'unavailable' || !patient ? (
                    <Card
                        sx={{
                            borderRadius: 2.5,
                            backgroundColor: dark ? '#0E261E' : '#ffffff',
                            border: '1px solid',
                            borderColor: dark ? 'rgba(255,255,255,0.1)' : 'rgba(0,0,0,0.08)',
                        }}
                    >
                        <CardContent className="p-8 text-center">
                            <WarningAmberIcon color="warning" sx={{ fontSize: 48, mb: 1.5 }} />
                            <Typography variant="h6" fontWeight={700} color="text.primary" gutterBottom>
                                {t('notifications.review.testUnavailableTitle') ||
                                    'Associated Test Unavailable'}
                            </Typography>
                            <Typography variant="body2" color="text.secondary" className="max-w-md mx-auto mb-4">
                                {t('notifications.review.testUnavailableDesc') ||
                                    'The test referenced by this notification could not be found or may have been removed.'}
                            </Typography>
                            <Button
                                component={Link}
                                href={dashboardBackHref}
                                variant="contained"
                                sx={{ textTransform: 'none', borderRadius: 2 }}
                            >
                                {t('notifications.review.backToDashboard') || 'Back to Dashboard'}
                            </Button>
                        </CardContent>
                    </Card>
                ) : (
                    <>
                        {/* Already-Decided / Stale Notification Alert */}
                        {testState === 'already_decided' && (
                            <Alert
                                severity={
                                    patient.status === 'Confirmed' || patient.status === 'SentToHIS'
                                        ? 'success'
                                        : patient.status.includes('Rejected') || patient.status === 'FailedToSend'
                                            ? 'warning'
                                            : 'info'
                                }
                                icon={<InfoOutlinedIcon />}
                                sx={{ mb: 3, borderRadius: 2 }}
                            >
                                <AlertTitle sx={{ fontWeight: 700 }}>
                                    {t('notifications.review.alreadyDecidedTitle') ||
                                        'Workflow Decision Already Recorded'}
                                </AlertTitle>
                                {t('notifications.review.alreadyDecidedDesc', {
                                    status: t(`status.${patient.status}`) || patient.status,
                                }) ||
                                    `This test is currently in status "${patient.status}". Review actions are no longer required; full details and audit history are shown below.`}
                            </Alert>
                        )}

                        <Card
                            sx={{
                                borderRadius: 2.5,
                                backgroundColor: dark ? 'var(--clr-bg-content-dark, #0E261E)' : '#ffffff',
                                border: '1px solid',
                                borderColor: dark ? 'rgba(255,255,255,0.1)' : 'rgba(0,0,0,0.08)',
                                boxShadow: dark
                                    ? '0 4px 12px rgba(0,0,0,0.35)'
                                    : '0 2px 8px rgba(0,0,0,0.05)',
                            }}
                        >
                            <CardContent className="p-5 sm:p-6">
                                {/* Status & Role-Based Review Action Bar */}
                                <Paper
                                    className="p-4 mb-6 flex flex-wrap items-center justify-between gap-4"
                                    elevation={0}
                                    sx={{
                                        backgroundColor: dark ? 'rgba(15, 23, 42, 0.55)' : '#f1f5f9',
                                        border: '1px solid',
                                        borderColor: dark ? 'rgba(255,255,255,0.1)' : 'rgba(0,0,0,0.08)',
                                        borderRadius: 2,
                                    }}
                                >
                                    <Box>
                                        <Typography variant="caption" color="text.secondary" display="block">
                                            {t('tests.testId') || 'Test ID'} #{patient.id} •{' '}
                                            {t('common.status') || 'Current Status'}
                                        </Typography>
                                        <Box className="flex items-center flex-wrap gap-1.5 mt-1">
                                            <Chip
                                                label={t(`status.${patient.status}`) || patient.status}
                                                color={statusColor}
                                                size="small"
                                                sx={{ fontWeight: 700 }}
                                            />
                                            {patient.isDirectExpertDecision && (
                                                <Chip
                                                    label={
                                                        t('supervisor.directReviewBadge') ||
                                                        'Direct Expert Decision'
                                                    }
                                                    color="secondary"
                                                    size="small"
                                                    variant="outlined"
                                                    sx={{ fontWeight: 600 }}
                                                />
                                            )}
                                            <DelayFlagChip delaySummary={patient.delaySummary} hideWhenOnTime />
                                        </Box>
                                    </Box>

                                    {/* Role-Aware Decision Buttons */}
                                    <Box className="flex flex-wrap items-center gap-2">
                                        {hasExpertActions && (
                                            <>
                                                {availableActions.canExpertConfirm && (
                                                    <Button
                                                        variant="contained"
                                                        color="success"
                                                        startIcon={<CheckCircleIcon />}
                                                        onClick={() => setExpertConfirmOpen(true)}
                                                        disabled={actionLoading}
                                                        sx={{ textTransform: 'none', fontWeight: 600 }}
                                                    >
                                                        {t('supervisor.confirmTest') || 'Confirm Test'}
                                                    </Button>
                                                )}
                                                {availableActions.canExpertReject && (
                                                    <Button
                                                        variant="contained"
                                                        color="error"
                                                        startIcon={<CancelIcon />}
                                                        onClick={() => setExpertRejectOpen(true)}
                                                        disabled={actionLoading}
                                                        sx={{ textTransform: 'none', fontWeight: 600 }}
                                                    >
                                                        {t('supervisor.rejectTest') || 'Reject Test'}
                                                    </Button>
                                                )}
                                            </>
                                        )}

                                        {hasInspectorActions && (
                                            <>
                                                {availableActions.canInspectorForward && (
                                                    <Button
                                                        variant={hasExpertActions ? 'outlined' : 'contained'}
                                                        color="success"
                                                        startIcon={<SendIcon />}
                                                        onClick={() => setInspectorForwardOpen(true)}
                                                        disabled={actionLoading}
                                                        sx={{ textTransform: 'none', fontWeight: 600 }}
                                                    >
                                                        {t('inspector.forwardTest') || 'Forward'}
                                                    </Button>
                                                )}
                                                {availableActions.canInspectorRetest && (
                                                    <Button
                                                        variant={hasExpertActions ? 'outlined' : 'contained'}
                                                        color="warning"
                                                        startIcon={<ReplayIcon />}
                                                        onClick={() => setInspectorRetestOpen(true)}
                                                        disabled={actionLoading}
                                                        sx={{ textTransform: 'none', fontWeight: 600 }}
                                                    >
                                                        {t('inspector.retestTest') || 'Retest'}
                                                    </Button>
                                                )}
                                            </>
                                        )}

                                        {!hasAnyDecisionAction && (
                                            <Chip
                                                label={
                                                    testState === 'already_decided'
                                                        ? (t('notifications.review.decisionCompletedChip') ||
                                                            'Decision Completed')
                                                        : (t('supervisor.viewOnlyMode') || 'View Only Mode')
                                                }
                                                variant="outlined"
                                                sx={{ fontWeight: 600 }}
                                            />
                                        )}
                                    </Box>
                                </Paper>

                                {/* 3-Stage Workflow Timing Timeline */}
                                <TestWorkflowTimeline patient={patient} />

                                {/* Patient & Sample Information */}
                                <Typography variant="subtitle1" color="text.primary" fontWeight={700} sx={{ mb: 2 }}>
                                    {t('tests.patientAndSampleInfo') || 'Patient & Sample Information'}
                                </Typography>
                                <Box
                                    sx={{
                                        display: 'grid',
                                        gridTemplateColumns: {
                                            xs: '1fr',
                                            sm: 'repeat(2, 1fr)',
                                            md: 'repeat(4, 1fr)',
                                        },
                                        gap: 2.5,
                                        mb: 3,
                                    }}
                                >
                                    <Box>
                                        <Typography variant="caption" color="text.secondary" display="block">
                                            {t('tests.donorName') || 'Donor Name'}
                                        </Typography>
                                        <Typography variant="body1" fontWeight={600} color="text.primary">
                                            {patient.donorId || '-'}
                                        </Typography>
                                    </Box>
                                    <Box>
                                        <Typography variant="caption" color="text.secondary" display="block">
                                            {t('tests.patientCode') || 'Patient Code'}
                                        </Typography>
                                        <Typography variant="body1" fontWeight={600} color="text.primary">
                                            {patient.patientId || '-'}
                                        </Typography>
                                    </Box>
                                    <Box>
                                        <Typography variant="caption" color="text.secondary" display="block">
                                            {t('tests.collectionSite') || 'Collection Site'}
                                        </Typography>
                                        <Typography variant="body1" fontWeight={600} color="text.primary">
                                            {patient.collectionSite || '-'}
                                        </Typography>
                                    </Box>
                                    <Box>
                                        <Typography variant="caption" color="text.secondary" display="block">
                                            {t('tests.cupLotNumber') || 'Cup Lot Number'}
                                        </Typography>
                                        <Typography variant="body1" fontWeight={600} color="text.primary">
                                            {patient.cupLotNumber || '-'}
                                        </Typography>
                                    </Box>
                                </Box>

                                <Divider sx={{ my: 3 }} />

                                {/* Device & Location Details */}
                                <Typography variant="subtitle1" color="text.primary" fontWeight={700} sx={{ mb: 2 }}>
                                    {t('tests.deviceAndLocationDetails') || 'Device & Location Details'}
                                </Typography>
                                <Box
                                    sx={{
                                        display: 'grid',
                                        gridTemplateColumns: {
                                            xs: '1fr',
                                            sm: 'repeat(2, 1fr)',
                                            md: 'repeat(4, 1fr)',
                                        },
                                        gap: 2.5,
                                        mb: 3,
                                    }}
                                >
                                    <Box>
                                        <Typography variant="caption" color="text.secondary" display="block">
                                            {t('tests.deviceName') || 'Device Name'}
                                        </Typography>
                                        <Typography variant="body1" color="text.primary">
                                            {patient.device?.name || (patient as any).deviceName || '-'}
                                        </Typography>
                                    </Box>
                                    <Box>
                                        <Typography variant="caption" color="text.secondary" display="block">
                                            {t('tests.deviceCode') || 'Device Code'}
                                        </Typography>
                                        <Typography variant="body1" color="text.primary">
                                            {patient.device?.deviceCode || (patient as any).deviceCode || '-'}
                                        </Typography>
                                    </Box>
                                    <Box>
                                        <Typography variant="caption" color="text.secondary" display="block">
                                            {t('tests.deviceType') || 'Device Type'}
                                        </Typography>
                                        <Typography variant="body1" color="text.primary">
                                            {patient.device?.deviceTypeName || (patient as any).deviceTypeName || '-'}
                                        </Typography>
                                    </Box>
                                    <Box>
                                        <Typography variant="caption" color="text.secondary" display="block">
                                            {t('tests.location') || 'Location'}
                                        </Typography>
                                        <Typography variant="body1" color="text.primary">
                                            {patient.device?.locationName || (patient as any).locationName || '-'}
                                        </Typography>
                                    </Box>
                                </Box>

                                {/* Two-Column Clinical Review Section: Results Table + File / Attribution / History */}
                                <Divider sx={{ my: 3 }} />

                                <Box
                                    sx={{
                                        display: 'grid',
                                        gridTemplateColumns: { xs: '1fr', lg: '1fr 1fr' },
                                        gap: 3,
                                        alignItems: 'start',
                                    }}
                                >
                                    {/* Column 1: Software Results & Visual Results */}
                                    <Paper
                                        variant="outlined"
                                        sx={{
                                            p: 2.5,
                                            borderRadius: 2,
                                            backgroundColor: dark ? 'rgba(15, 23, 42, 0.35)' : '#ffffff',
                                            borderColor: dark ? 'rgba(255,255,255,0.1)' : 'rgba(0,0,0,0.08)',
                                        }}
                                    >
                                        <Box className="flex items-center justify-between mb-3">
                                            <Typography variant="subtitle1" fontWeight={700} color="text.primary">
                                                {t('tests.testParameters') || 'Software & Visual Test Results'}
                                            </Typography>
                                            <Chip
                                                size="small"
                                                color="primary"
                                                variant="outlined"
                                                label={`${patient.tests?.length || 0} ${t('tests.substances') || 'Substances'}`}
                                            />
                                        </Box>

                                        <TableContainer
                                            component={Paper}
                                            variant="outlined"
                                            sx={{
                                                borderRadius: 1.5,
                                                borderColor: dark
                                                    ? 'rgba(255,255,255,0.08)'
                                                    : 'rgba(0,0,0,0.06)',
                                            }}
                                        >
                                            <Table size="small">
                                                <TableHead
                                                    sx={{
                                                        backgroundColor: dark
                                                            ? 'rgba(15, 23, 42, 0.8)'
                                                            : '#f8fafc',
                                                    }}
                                                >
                                                    <TableRow>
                                                        <TableCell align={isRtl ? 'right' : 'left'} sx={{ fontWeight: 700 }}>
                                                            {t('tests.parameter') || 'Substance'}
                                                        </TableCell>
                                                        <TableCell align={isRtl ? 'left' : 'right'} sx={{ fontWeight: 700 }}>
                                                            {t('tests.result') || 'Software Result'}
                                                        </TableCell>
                                                        <TableCell align={isRtl ? 'left' : 'right'} sx={{ fontWeight: 700 }}>
                                                            {t('tests.interpretation') || 'Visual Result'}
                                                        </TableCell>
                                                    </TableRow>
                                                </TableHead>
                                                <TableBody>
                                                    {patient.tests && patient.tests.length > 0 ? (
                                                        patient.tests.map((row) => (
                                                            <TableRow
                                                                key={row.id}
                                                                sx={{ '&:last-child td, &:last-child th': { border: 0 } }}
                                                            >
                                                                <TableCell
                                                                    component="th"
                                                                    scope="row"
                                                                    align={isRtl ? 'right' : 'left'}
                                                                    sx={{ fontWeight: 600 }}
                                                                >
                                                                    {row.substance}
                                                                </TableCell>
                                                                <TableCell align={isRtl ? 'left' : 'right'}>
                                                                    {row.softwareResult || '-'}
                                                                </TableCell>
                                                                <TableCell align={isRtl ? 'left' : 'right'}>
                                                                    {row.visualResult || '-'}
                                                                </TableCell>
                                                            </TableRow>
                                                        ))
                                                    ) : (
                                                        <TableRow>
                                                            <TableCell colSpan={3} align="center" sx={{ py: 3, color: 'text.secondary' }}>
                                                                {t('notifications.review.noSubstances') ||
                                                                    'No substance test rows recorded for this sample.'}
                                                            </TableCell>
                                                        </TableRow>
                                                    )}
                                                </TableBody>
                                            </Table>
                                        </TableContainer>
                                    </Paper>

                                    {/* Column 2: Attachment, Previous Decisions & Chronological Audit Trail */}
                                    <Stack spacing={2.5}>
                                        {/* Document Attachment Section */}
                                        <Paper
                                            variant="outlined"
                                            sx={{
                                                p: 2.5,
                                                borderRadius: 2,
                                                backgroundColor: dark ? 'rgba(15, 23, 42, 0.35)' : '#f8fafc',
                                                borderColor: dark ? 'rgba(255,255,255,0.1)' : 'rgba(0,0,0,0.08)',
                                            }}
                                        >
                                            <Typography variant="subtitle1" fontWeight={700} color="text.primary" sx={{ mb: 1.5 }}>
                                                {t('tests.testDocumentAttachment') || 'Associated Test Document (PDF / Image)'}
                                            </Typography>

                                            {attachment ? (
                                                <Box className="flex flex-col gap-3">
                                                    <Box className="flex items-center gap-3">
                                                        {attachment.isImage ? (
                                                            <ImageIcon sx={{ color: 'primary.main', fontSize: 34 }} />
                                                        ) : (
                                                            <PictureAsPdfIcon sx={{ color: 'error.main', fontSize: 34 }} />
                                                        )}
                                                        <Box className="min-w-0">
                                                            <Typography variant="body2" fontWeight={700} className="truncate">
                                                                {attachment.name}
                                                            </Typography>
                                                            <Box className="flex items-center flex-wrap gap-1 mt-0.5">
                                                                <Chip
                                                                    size="small"
                                                                    variant="outlined"
                                                                    color={attachment.isImage ? 'primary' : 'error'}
                                                                    label={
                                                                        attachment.isImage
                                                                            ? (t('tests.imageDocument') || 'Image Document')
                                                                            : (t('tests.pdfDocument') || 'PDF Document')
                                                                    }
                                                                    sx={{ height: 20, fontSize: '0.7rem' }}
                                                                />
                                                                {isPdfIngested && (
                                                                    <Chip
                                                                        size="small"
                                                                        variant="outlined"
                                                                        color="info"
                                                                        label={
                                                                            t('tests.receivedViaPdfIngestion') ||
                                                                            'Received via PDF Ingestion'
                                                                        }
                                                                        sx={{ height: 20, fontSize: '0.7rem' }}
                                                                    />
                                                                )}
                                                                <Typography variant="caption" color="text.secondary">
                                                                    {attachment.createdAt}
                                                                </Typography>
                                                            </Box>
                                                        </Box>
                                                    </Box>

                                                    <Box className="flex flex-wrap items-center gap-1.5">
                                                        <Button
                                                            component="a"
                                                            href={attachment.downloadUrl || `/tests/${patient.id}/file/download`}
                                                            variant="contained"
                                                            size="small"
                                                            startIcon={<DownloadIcon />}
                                                            sx={{ textTransform: 'none', borderRadius: 1.5 }}
                                                        >
                                                            {t('common.download') || 'Download'}
                                                        </Button>
                                                        <Button
                                                            variant="outlined"
                                                            size="small"
                                                            startIcon={<VisibilityIcon />}
                                                            onClick={() => {
                                                                setStagedDocument(null);
                                                                setViewerOpen(true);
                                                            }}
                                                            sx={{ textTransform: 'none', borderRadius: 1.5 }}
                                                        >
                                                            {t('common.preview') || 'Preview'}
                                                        </Button>

                                                        {canManageAttachment && (
                                                            <>
                                                                <input
                                                                    ref={fileInputRef}
                                                                    type="file"
                                                                    accept=".pdf,image/*"
                                                                    style={{ display: 'none' }}
                                                                    onChange={handleFileChange}
                                                                />
                                                                <Button
                                                                    variant="outlined"
                                                                    size="small"
                                                                    startIcon={
                                                                        uploading ? (
                                                                            <CircularProgress size={16} />
                                                                        ) : (
                                                                            <CloudUploadIcon />
                                                                        )
                                                                    }
                                                                    disabled={uploading}
                                                                    onClick={() => fileInputRef.current?.click()}
                                                                    sx={{ textTransform: 'none', borderRadius: 1.5 }}
                                                                >
                                                                    {t('common.replace') || 'Replace'}
                                                                </Button>
                                                                <Tooltip title={t('tests.removeDocument') || 'Remove attachment'}>
                                                                    <IconButton
                                                                        color="error"
                                                                        size="small"
                                                                        onClick={() => setDeleteModalOpen(true)}
                                                                        disabled={uploading || isDeleting}
                                                                    >
                                                                        <DeleteOutlineIcon />
                                                                    </IconButton>
                                                                </Tooltip>
                                                            </>
                                                        )}
                                                    </Box>
                                                </Box>
                                            ) : (
                                                <Box className="py-2">
                                                    <Typography variant="body2" color="text.secondary" sx={{ mb: canManageAttachment ? 2 : 0 }}>
                                                        {isPdfIngested
                                                            ? (t('tests.pdfIngestedUnavailable') ||
                                                                'This test was received via direct PDF ingestion. Manual document upload is not available.')
                                                            : canManageAttachment
                                                                ? (t('tests.noDocumentAttachedEmployee') ||
                                                                    'No document attached to this test. You can upload a PDF or image report.')
                                                                : (t('tests.noDocumentAttachedOther') ||
                                                                    'No document has been attached to this test.')}
                                                    </Typography>
                                                    {canManageAttachment && (
                                                        <>
                                                            <input
                                                                ref={fileInputRef}
                                                                type="file"
                                                                accept=".pdf,image/*"
                                                                style={{ display: 'none' }}
                                                                onChange={handleFileChange}
                                                            />
                                                            <Button
                                                                variant="contained"
                                                                size="small"
                                                                startIcon={
                                                                    uploading ? (
                                                                        <CircularProgress size={16} color="inherit" />
                                                                    ) : (
                                                                        <CloudUploadIcon />
                                                                    )
                                                                }
                                                                disabled={uploading}
                                                                onClick={() => fileInputRef.current?.click()}
                                                                sx={{ textTransform: 'none', borderRadius: 1.5 }}
                                                            >
                                                                {t('tests.uploadDocument') || 'Upload PDF / Image'}
                                                            </Button>
                                                        </>
                                                    )}
                                                </Box>
                                            )}
                                        </Paper>

                                        {/* Inspector Previous Decision Attribution */}
                                        {(patient.inspectedBy || patient.reviewedBy) && (() => {
                                            const inspectorInfo = patient.inspectedBy || patient.reviewedBy!;
                                            return (
                                                <Paper
                                                    variant="outlined"
                                                    sx={{
                                                        p: 2,
                                                        borderRadius: 2,
                                                        backgroundColor: dark ? 'rgba(15, 23, 42, 0.35)' : '#f8fafc',
                                                        borderColor: dark ? 'rgba(255,255,255,0.1)' : 'rgba(0,0,0,0.08)',
                                                    }}
                                                >
                                                    <Typography variant="subtitle2" fontWeight={700} sx={{ mb: 1.5 }}>
                                                        {t('tests.inspectorAttribution') || 'Inspector Review Attribution'}
                                                    </Typography>
                                                    <Box
                                                        sx={{
                                                            display: 'grid',
                                                            gridTemplateColumns: 'repeat(2, 1fr)',
                                                            gap: 1.5,
                                                        }}
                                                    >
                                                        <Box>
                                                            <Typography variant="caption" color="text.secondary" display="block">
                                                                {t('tests.inspector') || 'Inspector'}
                                                            </Typography>
                                                            <Typography variant="body2" fontWeight={600}>
                                                                {inspectorInfo.name || inspectorInfo.email || '-'}
                                                            </Typography>
                                                        </Box>
                                                        <Box>
                                                            <Typography variant="caption" color="text.secondary" display="block">
                                                                {t('tests.action') || 'Action'}
                                                            </Typography>
                                                            <Chip
                                                                size="small"
                                                                variant="outlined"
                                                                color={inspectorInfo.action === 'INSPECTOR_ACCEPT' ? 'success' : 'error'}
                                                                label={t(`status.${inspectorInfo.action}`) || inspectorInfo.action}
                                                                sx={{ mt: 0.25, fontWeight: 600 }}
                                                            />
                                                        </Box>
                                                        <Box>
                                                            <Typography variant="caption" color="text.secondary" display="block">
                                                                {t('tests.inspectedTime') || 'Inspection Time'}
                                                            </Typography>
                                                            <Typography variant="body2">
                                                                {inspectorInfo.at || inspectorInfo.reviewedAt || '-'}
                                                            </Typography>
                                                        </Box>
                                                        {inspectorInfo.reason && (
                                                            <Box sx={{ gridColumn: '1 / -1' }}>
                                                                <Typography variant="caption" color="text.secondary" display="block">
                                                                    {t('tests.reason') || 'Reason / Notes'}
                                                                </Typography>
                                                                <Typography variant="body2">{inspectorInfo.reason}</Typography>
                                                            </Box>
                                                        )}
                                                    </Box>
                                                </Paper>
                                            );
                                        })()}

                                        {/* Expert Decision Attribution */}
                                        {patient.confirmedBy && (() => {
                                            const isConfirm =
                                                patient.confirmedBy.action === 'EXPERT_CONFIRM' ||
                                                patient.confirmedBy.action === 'SUPERVISOR_CONFIRM';
                                            return (
                                                <Paper
                                                    variant="outlined"
                                                    sx={{
                                                        p: 2,
                                                        borderRadius: 2,
                                                        backgroundColor: dark ? 'rgba(15, 23, 42, 0.35)' : '#f8fafc',
                                                        borderColor: isConfirm ? 'success.main' : 'error.main',
                                                    }}
                                                >
                                                    <Typography variant="subtitle2" fontWeight={700} sx={{ mb: 1.5 }}>
                                                        {t('tests.supervisorAttribution') || 'Expert Confirmation Attribution'}
                                                    </Typography>
                                                    <Box
                                                        sx={{
                                                            display: 'grid',
                                                            gridTemplateColumns: 'repeat(2, 1fr)',
                                                            gap: 1.5,
                                                        }}
                                                    >
                                                        <Box>
                                                            <Typography variant="caption" color="text.secondary" display="block">
                                                                {t('tests.supervisor') || 'Expert'}
                                                            </Typography>
                                                            <Typography variant="body2" fontWeight={600}>
                                                                {patient.confirmedBy.name || patient.confirmedBy.email || '-'}
                                                            </Typography>
                                                        </Box>
                                                        <Box>
                                                            <Typography variant="caption" color="text.secondary" display="block">
                                                                {t('tests.action') || 'Action'}
                                                            </Typography>
                                                            <Chip
                                                                size="small"
                                                                variant="outlined"
                                                                color={isConfirm ? 'success' : 'error'}
                                                                label={
                                                                    isConfirm
                                                                        ? (t('status.Confirmed') || 'Confirmed')
                                                                        : (t('status.Supervisor Rejected') || 'Expert Rejected')
                                                                }
                                                                sx={{ mt: 0.25, fontWeight: 600 }}
                                                            />
                                                        </Box>
                                                        <Box>
                                                            <Typography variant="caption" color="text.secondary" display="block">
                                                                {t('tests.confirmedTime') || 'Confirm Time'}
                                                            </Typography>
                                                            <Typography variant="body2">
                                                                {patient.confirmedBy.at || patient.confirmedBy.reviewedAt || '-'}
                                                            </Typography>
                                                        </Box>
                                                        {patient.confirmedBy.reason && (
                                                            <Box sx={{ gridColumn: '1 / -1' }}>
                                                                <Typography variant="caption" color="text.secondary" display="block">
                                                                    {t('tests.reason') || 'Expert Notes / Reason'}
                                                                </Typography>
                                                                <Typography variant="body2">{patient.confirmedBy.reason}</Typography>
                                                            </Box>
                                                        )}
                                                    </Box>
                                                </Paper>
                                            );
                                        })()}

                                        {/* Chronological Test History & Audit Trail */}
                                        <TestHistoryTimeline history={patient.history || []} compact />
                                    </Stack>
                                </Box>
                            </CardContent>
                        </Card>

                        {/* Shared Workflow Decision Dialogs */}
                        <ExpertConfirmDialog
                            open={expertConfirmOpen}
                            test={patient}
                            loading={actionLoading}
                            onClose={() => setExpertConfirmOpen(false)}
                            onConfirm={handleExpertConfirm}
                        />
                        <ExpertRejectDialog
                            open={expertRejectOpen}
                            test={patient}
                            loading={actionLoading}
                            onClose={() => setExpertRejectOpen(false)}
                            onReject={handleExpertReject}
                        />
                        <InspectorForwardDialog
                            open={inspectorForwardOpen}
                            test={patient}
                            loading={actionLoading}
                            onClose={() => setInspectorForwardOpen(false)}
                            onForward={handleInspectorForward}
                        />
                        <InspectorRetestDialog
                            open={inspectorRetestOpen}
                            test={patient}
                            loading={actionLoading}
                            onClose={() => setInspectorRetestOpen(false)}
                            onRetest={handleInspectorRetest}
                        />

                        {/* Document Preview Modal */}
                        <DocumentViewerModal
                            open={viewerOpen}
                            onClose={() => {
                                setViewerOpen(false);
                                if (stagedDocument?.fileObject) {
                                    URL.revokeObjectURL(stagedDocument.url);
                                    setStagedDocument(null);
                                }
                            }}
                            document={stagedDocument || attachment}
                            mode={viewerMode}
                            onUpload={canManageAttachment ? executeUpload : undefined}
                            onDelete={canManageAttachment ? () => setDeleteModalOpen(true) : undefined}
                            onDownload={() => {
                                setSnackbar({
                                    open: true,
                                    message: t('tests.downloadStarted') || 'Starting document download...',
                                    severity: 'info',
                                });
                            }}
                            uploading={uploading}
                        />

                        {/* Employee Attachment Removal Modal */}
                        {canManageAttachment && (
                            <Dialog
                                open={deleteModalOpen}
                                onClose={() => !isDeleting && setDeleteModalOpen(false)}
                                maxWidth="xs"
                                fullWidth
                            >
                                <DialogTitle>{t('tests.confirmRemovalTitle') || 'Confirm Document Removal'}</DialogTitle>
                                <DialogContent>
                                    <Typography variant="body2" color="text.secondary">
                                        {t('tests.confirmRemovalDescription') ||
                                            'Are you sure you want to remove this attached file? This action cannot be undone.'}
                                    </Typography>
                                </DialogContent>
                                <DialogActions>
                                    <Button
                                        onClick={() => setDeleteModalOpen(false)}
                                        disabled={isDeleting}
                                        color="inherit"
                                    >
                                        {t('common.cancel') || 'Cancel'}
                                    </Button>
                                    <Button
                                        onClick={confirmDeleteFile}
                                        disabled={isDeleting}
                                        variant="contained"
                                        color="error"
                                    >
                                        {isDeleting
                                            ? (t('common.loading') || 'Removing...')
                                            : (t('tests.removeDocument') || 'Remove Document')}
                                    </Button>
                                </DialogActions>
                            </Dialog>
                        )}
                    </>
                )}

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

export default NotificationReview;
