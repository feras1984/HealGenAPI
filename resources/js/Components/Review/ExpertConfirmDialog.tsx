import React, { useState } from 'react';
import {
    Dialog,
    DialogTitle,
    DialogContent,
    DialogContentText,
    DialogActions,
    Button,
    TextField,
} from '@mui/material';
import CheckCircleIcon from '@mui/icons-material/CheckCircle';
import { useTranslation } from 'react-i18next';
import PatientHeader from '@/models/patient/PatientHeader';

export interface ExpertConfirmDialogProps {
    open: boolean;
    test: PatientHeader | null;
    loading: boolean;
    onClose: () => void;
    onConfirm: (note?: string) => Promise<void> | void;
}

export const ExpertConfirmDialog: React.FC<ExpertConfirmDialogProps> = ({
    open,
    test,
    loading,
    onClose,
    onConfirm,
}) => {
    const { t } = useTranslation();
    const [note, setNote] = useState<string>('');

    if (!test) return null;

    const handleConfirm = async () => {
        await onConfirm(note);
        setNote('');
    };

    const patientLabel = test.patientId || test.donorId || '';

    return (
        <Dialog open={open} onClose={() => !loading && onClose()} maxWidth="xs" fullWidth>
            <DialogTitle className="font-semibold flex items-center gap-2">
                <CheckCircleIcon color="success" />
                <span>{t('dialogs.confirmTestTitle', { id: test.id }) || `Confirm Test #${test.id}?`}</span>
            </DialogTitle>
            <DialogContent>
                <DialogContentText className="mb-3">
                    {t('dialogs.confirmTestDesc', { id: test.id, patient: patientLabel }) || (
                        <>
                            Are you sure you want to confirm test <strong>#{test.id}</strong> (Patient: {patientLabel})?
                            <br />
                            This test will be marked as <strong>Confirmed</strong> and dispatched to the HIS integration pipeline.
                        </>
                    )}
                </DialogContentText>
                <TextField
                    fullWidth
                    size="small"
                    label={`${t('forms.supervisorNote') || 'Expert Note'} (${t('forms.optional') || 'Optional'})`}
                    placeholder={t('placeholders.supervisorNote') || 'Add optional notes...'}
                    value={note}
                    onChange={(e) => setNote(e.target.value)}
                    multiline
                    rows={2}
                    inputProps={{ maxLength: 1000 }}
                />
            </DialogContent>
            <DialogActions className="p-4 pt-0">
                <Button onClick={onClose} disabled={loading} color="inherit">
                    {t('common.cancel') || 'Cancel'}
                </Button>
                <Button
                    onClick={handleConfirm}
                    disabled={loading}
                    variant="contained"
                    color="success"
                    autoFocus
                >
                    {loading
                        ? (t('dialogs.confirming') || 'Confirming...')
                        : (t('dialogs.confirmAndSendAction') || 'Confirm Test & Send to HIS')}
                </Button>
            </DialogActions>
        </Dialog>
    );
};

export default ExpertConfirmDialog;
