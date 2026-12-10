export type ReviewSummary = {
    id: number;
    trainer_name_snapshot: string;
    training_name_snapshot: string;
    submitted_at: string;
    training_date: string | null;
};

export const reviewDate = new Intl.DateTimeFormat('id-ID', {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: 'Asia/Jakarta',
});

export const trainingDateLabel = new Intl.DateTimeFormat('id-ID', {
    dateStyle: 'medium',
    timeZone: 'UTC',
});
