/// La phrase montrée quand une action est gardée sur le téléphone parce
/// qu'il n'y a pas Internet. Elle partira toute seule au retour du réseau.
const pendingSyncMessage = 'Enregistré, en attente de synchronisation.';

/// Choisit la bonne phrase : [online] vrai = le serveur a reçu l'action,
/// faux = elle attend sur le téléphone.
String savedMessage(bool online, String onlineText) =>
    online ? onlineText : pendingSyncMessage;
