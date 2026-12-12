class PatientTest {
    id: number;
    patientHeaderId: number;
    substance: string;
    drugId?: number | null;
    drugCode?: string;
    drugName?: string | null;
    cutOff?: number | null;
    softwareResult: string;
    visualResult: string;
    createdAt: string;

    constructor({
        id = -1,
        patientHeaderId = -1,
        substance = '',
        drugId = null as number | null,
        drugCode = undefined as string | undefined,
        drugName = null as string | null,
        cutOff = null as number | null,
        softwareResult = '',
        visualResult = '',
        createdAt = '',
    }) {
        this.id = id;
        this.patientHeaderId = patientHeaderId;
        this.substance = substance;
        this.drugId = drugId;
        this.drugCode = drugCode ?? substance;
        this.drugName = drugName;
        this.cutOff = cutOff;
        this.softwareResult = softwareResult;
        this.visualResult = visualResult;
        this.createdAt = createdAt;
    }
}

export default PatientTest;
