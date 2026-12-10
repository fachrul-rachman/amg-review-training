export type User = { id: number; name: string };

export type Account = User & { phone: string; is_active: boolean };

export type Auth = { user: User | null };
