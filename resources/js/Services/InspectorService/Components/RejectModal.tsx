import React from 'react';
import { useInspectorContext } from "@/Services/InspectorService/State/InspectorContext";
import InspectorRetestDialog from "@/Components/Review/InspectorRetestDialog";

const RejectModal: React.FC = () => {
    const {
        selectedTest,
        isRejectModalOpen,
        closeRejectModal,
        handleRejectSubmit,
        actionLoading,
    } = useInspectorContext();

    return (
        <InspectorRetestDialog
            open={isRejectModalOpen}
            test={selectedTest}
            loading={actionLoading}
            onClose={closeRejectModal}
            onRetest={handleRejectSubmit}
        />
    );
};

export default RejectModal;
