import type { Booking, User } from '@/types';

/**
 * Welche Freigabe ist möglich und wie heißt der Button?
 *
 * - Genehmiger: stimmen für ihren Verein zu.
 * - Admins ohne Verein: geben direkt für alle frei; `forAll` blendet dazu einen Hinweis am Button ein.
 * - Admins mit Verein: stimmen standardmäßig nur für ihren Verein zu. Die Freigabe für alle
 *   erfordert immer den Haken – auch wenn der eigene Verein nicht (mehr) zustimmen kann;
 *   dann ist der Button bis zum Haken gesperrt (Schutz vor versehentlicher Admin-Freigabe).
 * - Gibt es nur einen Verein, entfällt die Unterscheidung: kein Haken, der Button heißt „Freigeben“.
 */
export function approvalInfo(b: Booking, user: User | null, asAdminChecked: boolean, severalClubs: boolean) {
    const club = b.can_approve_club;
    const admin = b.can_approve_admin;
    const adminWithClub = admin && !!user?.club && severalClubs;

    const showToggle = adminWithClub;
    const asAdmin = admin && (!adminWithClub || asAdminChecked);
    const forAll = admin && !user?.club && severalClubs;
    const disabled = adminWithClub && !club && !asAdminChecked;

    let hint: string | null = null;
    if (adminWithClub && !club) {
        const own = b.approvals.find((a) => a.club === user?.club);
        hint = own?.approved ? `${user?.club} hat bereits zugestimmt.` : `${user?.club} muss hier nicht zustimmen.`;
    }

    // Einheitlich: „Für <Verein> freigeben“ für die Vereinszustimmung,
    // „Als Admin für alle freigeben“ mit Haken, „Freigeben“ für Admins ohne Verein.
    let label: string;
    if (!severalClubs) {
        label = 'Freigeben';
    } else if (asAdmin) {
        label = user?.club ? 'Als Admin für alle freigeben' : 'Freigeben';
    } else {
        label = `Für ${user?.club ?? 'Verein'} freigeben`;
    }

    return { showToggle, forAll, asAdmin, disabled, hint, label };
}
