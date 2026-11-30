import React from 'react';
import { useInspectorContext } from "@/Services/InspectorService/State/InspectorContext";
import InspectorForwardDialog from "@/Components/Review/InspectorForwardDialog";

const AcceptConfirmDialog: React.FC = () => {
    const {
        selectedTest,
        isAcceptDialogOpen,
        closeAcceptDialog,
        handleAcceptConfirm,
        actionLoading,
    } = useInspectorContext();

    return (
        <InspectorForwardDialog
            open={isAcceptDialogOpen}
            test={selectedTest}
            loading={actionLoading}
            onClose={closeAcceptDialog}
            onForward={handleAcceptConfirm}
        />
    );
};

export default AcceptConfirmDialog;
