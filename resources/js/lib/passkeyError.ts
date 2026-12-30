import { InvalidDomainError, NotSupportedError, PasskeyExistsError, ServerError, UserCancelledError } from '@laravel/passkeys';

/**
 * Übersetzt Passkey-Fehler in verständliche Meldungen.
 * Gibt null zurück, wenn der Vorgang bewusst abgebrochen wurde.
 */
export function passkeyErrorMessage(e: unknown, fallback: string): string | null {
    if (e instanceof UserCancelledError) return null;
    if (e instanceof PasskeyExistsError) return 'Für dieses Gerät ist bereits ein Passkey eingerichtet.';
    if (e instanceof NotSupportedError) return 'Dieser Browser unterstützt keine Passkeys.';
    if (e instanceof InvalidDomainError) {
        return 'Passkeys funktionieren nur unter der konfigurierten Adresse (APP_URL). Bitte die Seite über diese Adresse aufrufen.';
    }
    if (e instanceof ServerError) {
        if (e.status === 419) return 'Deine Sitzung ist abgelaufen. Bitte lade die Seite neu und versuche es erneut.';
        if (e.status === 423) return 'Bitte bestätige zuerst erneut dein Passwort (Seite neu laden).';
        if (e.status === 429) return 'Zu viele Versuche. Bitte warte eine Minute.';
        return `${fallback} (${e.message})`;
    }
    return fallback;
}
