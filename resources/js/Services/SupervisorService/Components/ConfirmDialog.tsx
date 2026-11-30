import React from 'react';
import { useSupervisorContext } from "@/Services/SupervisorService/State/SupervisorContext";
import ExpertConfirmDialog from "@/Components/Review/ExpertConfirmDialog";

const ConfirmDialog: React.FC = () => {
    const {
        selectedTest,
        isConfirmDialogOpen,
        closeConfirmDialog,
        handleConfirmSubmit,
        actionLoading,
    } = useSupervisorContext();

    return (
        <ExpertConfirmDialog
            open={isConfirmDialogOpen}
            test={selectedTest}
            loading={actionLoading}
            onClose={closeConfirmDialog}
            onConfirm={handleConfirmSubmit}
        />
    );
};

export default ConfirmDialog;
