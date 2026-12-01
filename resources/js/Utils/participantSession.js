// Session participant stockée dans le localStorage après l'inscription.

export function getStoredSession() {
    try {
        return JSON.parse(localStorage.getItem("session"));
    } catch {
        return null;
    }
}

// Header attendu par l'API pour enregistrer ou supprimer sa propre session.
export function sessionTokenHeader(session = getStoredSession()) {
    return session?.token ? { "X-Session-Token": session.token } : {};
}

// Oublie la session en cours sans toucher au reste (langue choisie, etc.).
export function clearStoredSession() {
    localStorage.removeItem("session");
    localStorage.removeItem("isRegistered");
    localStorage.removeItem("participantNumber");
}
