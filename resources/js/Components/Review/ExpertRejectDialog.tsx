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
import CancelIcon from '@mui/icons-material/Cancel';
import { useForm, Controller, FormProvider } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { useTranslation } from 'react-i18next';
import PatientHeader from '@/models/patient/PatientHeader';

const createRejectSchema = (t: (key: string) => string) => z.object({
    reason: z
        .string()
        .trim()
        .min(3, t('validation.expertRejectionReasonMin') || 'Rejection reason is required (minimum 3 characters).')
        .max(1000, t('validation.expertRejectionReasonMax') || 'Rejection reason cannot exceed 1000 characters.'),
});

type RejectFormValues = {
    reason: string;
};

export interface ExpertRejectDialogProps {
    open: boolean;
    test: PatientHeader | null;
    loading: boolean;
    onClose: () => void;
    onReject: (reason: string) => Promise<void> | void;
}

export const ExpertRejectDialog: React.FC<ExpertRejectDialogProps> = ({
    open,
    test,
    loading,
    onClose,
    onReject,
}) => {
    const { t } = useTranslation();
    const rejectSchema = useMemo(() => createRejectSchema(t), [t]);

    const methods = useForm<RejectFormValues>({
        resolver: zodResolver(rejectSchema),
        defaultValues: { reason: '' },
        mode: 'onBlur',
    });

    const onSubmit = async (formData: RejectFormValues) => {
        await onReject(formData.reason);
        methods.reset();
    };

    if (!test) return null;

    return (
        <Dialog open={open} onClose={() => !loading && onClose()} maxWidth="sm" fullWidth>
            <DialogTitle className="font-semibold flex items-center gap-2">
                <CancelIcon color="error" />
                <span>{t('dialogs.expertRejectTitle', { id: test.id }) || `Reject Test #${test.id}`}</span>
            </DialogTitle>
            <FormProvider {...methods}>
                <Box component="form" onSubmit={methods.handleSubmit(onSubmit)} noValidate>
                    <DialogContent>
                        <DialogContentText className="mb-4">
                            {t('dialogs.expertRejectDesc', { id: test.id }) || (
                                <>
                                    Please provide a detailed rejection reason for test <strong>#{test.id}</strong>.
                                    This decision is final and will be recorded in the audit trail as an Expert rejection.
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
                                    label={`${t('forms.expertRejectionReason') || 'Rejection Reason'} *`}
                                    placeholder={
                                        t('placeholders.expertRejectionReason') ||
                                        'Provide explicit clinical or verification reason for rejecting this test...'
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
                            color="error"
                        >
                            {loading
                                ? (t('dialogs.expertRejecting') || 'Rejecting...')
                                : (t('dialogs.expertConfirmRejectAction') || 'Confirm Rejection')}
                        </Button>
                    </DialogActions>
                </Box>
            </FormProvider>
        </Dialog>
    );
};

export default ExpertRejectDialog;
