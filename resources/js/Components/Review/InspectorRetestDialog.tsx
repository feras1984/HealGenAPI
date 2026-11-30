import React, { useMemo } from 'react';
import {
    Dialog,
    DialogTitle,
    DialogContent,
    DialogContentText,
    DialogActions,
    Button,
    TextField,
    Box,
} from '@mui/material';
import ReplayIcon from '@mui/icons-material/Replay';
import { useForm, Controller, FormProvider } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { useTranslation } from 'react-i18next';
import PatientHeader from '@/models/patient/PatientHeader';

const createRetestSchema = (t: (key: string) => string) => z.object({
    reason: z
        .string()
        .trim()
        .min(3, t('validation.retestReasonMin') || t('validation.rejectionReasonMin') || 'Retest reason is required (minimum 3 characters).')
        .max(1000, t('validation.retestReasonMax') || t('validation.rejectionReasonMax') || 'Retest reason cannot exceed 1000 characters.'),
});

type RetestFormValues = {
    reason: string;
};

export interface InspectorRetestDialogProps {
    open: boolean;
    test: PatientHeader | null;
    loading: boolean;
    onClose: () => void;
    onRetest: (reason: string) => Promise<void> | void;
}

export const InspectorRetestDialog: React.FC<InspectorRetestDialogProps> = ({
    open,
    test,
    loading,
    onClose,
    onRetest,
}) => {
    const { t } = useTranslation();
    const retestSchema = useMemo(() => createRetestSchema(t), [t]);

    const methods = useForm<RetestFormValues>({
        resolver: zodResolver(retestSchema),
        defaultValues: { reason: '' },
        mode: 'onBlur',
    });

    const onSubmit = async (formData: RetestFormValues) => {
        await onRetest(formData.reason);
        methods.reset();
    };

    if (!test) return null;

    return (
        <Dialog open={open} onClose={() => !loading && onClose()} maxWidth="sm" fullWidth>
            <DialogTitle className="font-semibold flex items-center gap-2">
                <ReplayIcon color="warning" />
                <span>{t('dialogs.retestTestTitle', { id: test.id }) || `Request Retest for Test #${test.id}`}</span>
            </DialogTitle>
            <FormProvider {...methods}>
                <Box component="form" onSubmit={methods.handleSubmit(onSubmit)} noValidate>
                    <DialogContent>
                        <DialogContentText className="mb-4">
                            {t('dialogs.retestTestDesc', { id: test.id }) || (
                                <>
                                    Please provide a reason for requesting a retest of test <strong>#{test.id}</strong>.
                                    This reason will be recorded in the audit trail.
                                </>
                            )}
                        </DialogContentText>
                        <Controller
                            name="reason"
                            control={methods.control}
                            render={({ field, fieldState: { error } }) => (
                                <TextField
                                    {...field}
                                    autoFocus
                                    multiline
                                    rows={4}
                                    fullWidth
                                    label={`${t('forms.retestReason') || t('forms.rejectionReason') || 'Retest Reason'} *`}
                                    placeholder={
                                        t('placeholders.retestReason') ||
                                        t('placeholders.rejectionReason') ||
                                        'Provide explicit reason for requesting a retest...'
                                    }
                                    error={!!error}
                                    helperText={error?.message}
                                />
                            )}
                        />
                    </DialogContent>
                    <DialogActions className="p-4 pt-0">
                        <Button onClick={onClose} disabled={loading} color="inherit">
                            {t('common.cancel') || 'Cancel'}
                        </Button>
                        <Button
                            type="submit"
                            disabled={loading}
                            variant="contained"
                            color="warning"
                            startIcon={<ReplayIcon />}
                        >
                            {loading
                                ? (t('dialogs.retesting') || 'Requesting Retest...')
                                : (t('dialogs.confirmRetestAction') || 'Confirm Retest')}
                        </Button>
                    </DialogActions>
                </Box>
            </FormProvider>
        </Dialog>
    );
};

export default InspectorRetestDialog;
