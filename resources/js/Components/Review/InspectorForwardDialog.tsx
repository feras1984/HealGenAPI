import React from 'react';
import {
    Dialog,
    DialogTitle,
    DialogContent,
    DialogContentText,
    DialogActions,
    Button,
} from '@mui/material';
import SendIcon from '@mui/icons-material/Send';
import { useTranslation } from 'react-i18next';
import PatientHeader from '@/models/patient/PatientHeader';

export interface InspectorForwardDialogProps {
    open: boolean;
    test: PatientHeader | null;
    loading: boolean;
    onClose: () => void;
    onForward: () => Promise<void> | void;
}

export const InspectorForwardDialog: React.FC<InspectorForwardDialogProps> = ({
    open,
    test,
    loading,
    onClose,
    onForward,
}) => {
    const { t } = useTranslation();

    if (!test) return null;

    const patientLabel = test.patientId || test.donorId || '';

    return (
        <Dialog open={open} onClose={() => !loading && onClose()} maxWidth="xs" fullWidth>
            <DialogTitle className="font-semibold flex items-center gap-2">
                <SendIcon color="success" />
                <span>{t('dialogs.forwardTestTitle', { id: test.id }) || `Forward Test #${test.id}?`}</span>
            </DialogTitle>
            <DialogContent>
                <DialogContentText>
                    {t('dialogs.forwardTestDesc', { id: test.id, patient: patientLabel }) || (
                        <>
                            Are you sure you want to forward test <strong>#{test.id}</strong> (Patient: {patientLabel})?
                            <br />
                            This test will be forwarded to the next workflow stage (Expert Review).
                        </>
                    )}
                </DialogContentText>
            </DialogContent>
            <DialogActions className="p-4 pt-0">
                <Button onClick={onClose} disabled={loading} color="inherit">
                    {t('common.cancel') || 'Cancel'}
                </Button>
                <Button
                    onClick={onForward}
                    disabled={loading}
                    variant="contained"
                    color="success"
                    startIcon={<SendIcon />}
                    autoFocus
                >
                    {loading
                        ? (t('dialogs.forwarding') || 'Forwarding...')
                        : (t('dialogs.forwardAction') || 'Forward')}
                </Button>
            </DialogActions>
        </Dialog>
    );
};

export default InspectorForwardDialog;
