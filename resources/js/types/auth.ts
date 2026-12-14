export type User = {
    id: number;
    name: string;
    email: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

// "<module>.<action>", e.g. "users.view" — mirrors RolesAndPermissionsSeeder.
export type Permission = `${string}.${'view' | 'create' | 'edit' | 'delete'}`;

export type Auth = {
    user: User;
    roles: string[];
    can: Partial<Record<Permission, boolean>>;
};
