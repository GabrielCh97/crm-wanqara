// Estilo único de Wanqara para <input>, <select> y <textarea>.
export const inputClass =
    'h-10 w-full rounded-md border border-line-input bg-white px-3 text-sm text-ink transition-colors placeholder:text-ink-muted focus:border-primary-500 focus:ring-3 focus:ring-primary-100 focus:outline-none aria-invalid:border-error-ink disabled:bg-surface-muted read-only:bg-surface-muted';

export const roleLabels: Record<string, string> = {
    admin: 'Administrador',
    agente: 'Agente',
};

// Mismas claves que PipelineController::COLORS.
export const stageColors: Record<string, { label: string; dot: string }> = {
    neutral: { label: 'Gris', dot: 'bg-ink-muted' },
    primary: { label: 'Azul', dot: 'bg-primary-500' },
    info: { label: 'Celeste', dot: 'bg-info' },
    success: { label: 'Verde', dot: 'bg-success' },
    warning: { label: 'Amarillo', dot: 'bg-warning' },
    error: { label: 'Rojo', dot: 'bg-error' },
};

export const stageTypes = {
    open: 'Abierta',
    won: 'Ganado',
    lost: 'Perdido',
} as const;

export const channelLabels = {
    whatsapp: 'WhatsApp',
    messenger: 'Messenger',
    instagram: 'Instagram',
    tiktok: 'TikTok',
} as const;

export function initials(name: string): string {
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]!.toUpperCase())
        .join('');
}
