export const catalogs = {
    trainers: { title: 'Trainer', field: 'Nama trainer', input: 'name' },
    trainings: { title: 'Training', field: 'Nama training', input: 'name' },
    questions: { title: 'Pertanyaan', field: 'Teks pertanyaan', input: 'text' },
} as const;

export type Catalog = keyof typeof catalogs;

export type CatalogItem = {
    id: number;
    label: string;
    is_active: boolean;
};
