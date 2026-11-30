import React from 'react';
import { useSupervisorContext } from "@/Services/SupervisorService/State/SupervisorContext";
import ExpertRejectDialog from "@/Components/Review/ExpertRejectDialog";

const RejectModal: React.FC = () => {
    const {
        selectedTest,
        isRejectModalOpen,
        closeRejectModal,
        handleRejectSubmit,
        actionLoading,
    } = useSupervisorContext();

    return (
        <ExpertRejectDialog
            open={isRejectModalOpen}
            test={selectedTest}
            loading={actionLoading}
            onClose={closeRejectModal}
            onReject={handleRejectSubmit}
        />
    );
};

export default RejectModal;
