// Shared Wanqara field styles: one look for <input>, <select> and <textarea>.
export const inputClass =
    'h-10 w-full rounded-md border border-line-input bg-white px-3 text-sm text-ink transition-colors placeholder:text-ink-muted focus:border-primary-500 focus:ring-3 focus:ring-primary-100 focus:outline-none aria-invalid:border-error-ink disabled:bg-surface-muted read-only:bg-surface-muted';

export const roleLabels: Record<string, string> = {
    admin: 'Administrador',
    agente: 'Agente',
};

export const channelLabels = {
    whatsapp: 'WhatsApp',
    messenger: 'Messenger',
    instagram: 'Instagram',
} as const;

export function initials(name: string): string {
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]!.toUpperCase())
        .join('');
}
