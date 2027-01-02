import 'package:flutter/foundation.dart';

import 'app_locale.dart';
import 'english_texts.dart';

/// Donne le texte dans la langue choisie.
/// Le français est la clé. Sans traduction connue, on garde le français.
/// C'est la même règle que sur le site (resources/js/ui-preferences.js).
String tr(String french) {
  if (AppLocale.current.value.languageCode != 'en') return french;
  final text = french.replaceAll(_spaces, ' ').trim();
  // Un texte sur plusieurs lignes (un message puis sa date) : ligne par ligne.
  if (french.trim().contains('\n') && !hasEnglish(text)) {
    return french.split('\n').map(tr).join('\n');
  }
  if (!_letters.hasMatch(text)) return french;
  // Les textes déjà traduits sont gardés, pour ne pas chercher deux fois.
  if (_done.length > 2000) _done.clear();
  final english = _done[text] ??= _translate(text);
  // Rien de trouvé : on rend le texte tel qu'on l'a reçu.
  return english == text ? french : english;
}

final _spaces = RegExp(r'\s+');
final _letters = RegExp(r'\p{L}{2}| à ', unicode: true);
final _done = <String, String>{};

/// Le mot à mot d'abord, puis les phrases à trous, puis les textes en morceaux.
String _translate(String text) {
  final known = _english[text] ?? englishScreens[text] ?? englishServer[text];
  if (known != null) return known;
  for (final pattern in _patterns) {
    final match = pattern.search.firstMatch(text);
    if (match == null) continue;
    // « le {} » ne vaut que pour une date : « le projet » reste entier.
    if (pattern.onlyNumber && !_startsWithDigit.hasMatch(match[1]!)) continue;
    // « 3 produits » : rien qu'un nombre, pas « 1 : choisissez le produit ».
    if (pattern.counted && !_onlyDigits.hasMatch(match[1]!)) continue;
    var hole = 0;
    return pattern.english.replaceAllMapped('{}', (_) => tr(match[++hole]!));
  }
  return _translateParts(text);
}

final _countedWord = RegExp(r'^\{\} \p{L}+\{\}$', unicode: true);
final _startsWithDigit = RegExp(r'^\d');
final _onlyDigits = RegExp(r'^[\d\s.,]+$');

/// Une phrase à trous : « Page {} sur {} ».
typedef _Pattern = ({
  RegExp search,
  bool onlyNumber,
  bool counted,
  String english,
});

/// Toutes les phrases à trous, la plus longue d'abord.
final List<_Pattern> _patterns = () {
  final all = {...englishServer, ...englishScreens, ..._english};
  final keys = all.keys.where((key) => key.contains('{}')).toList()
    ..sort((a, b) => b.length.compareTo(a.length));
  return [
    for (final key in keys)
      (
        search: RegExp(
          '^${key.split('{}').map(RegExp.escape).join('(.*?)')}\$',
          dotAll: true,
        ),
        // « le 12/05 », « 3 produits » : il faut un nombre devant.
        onlyNumber:
            const {'le {}', 'au {}', 'du {}'}.contains(key) ||
            _countedWord.hasMatch(key),
        counted: _countedWord.hasMatch(key),
        english: all[key]!,
      ),
  ];
}();

const _months = {
  'janvier': 'January',
  'février': 'February',
  'mars': 'March',
  'avril': 'April',
  'mai': 'May',
  'juin': 'June',
  'juillet': 'July',
  'août': 'August',
  'septembre': 'September',
  'octobre': 'October',
  'novembre': 'November',
  'décembre': 'December',
};
final _sign = RegExp(r'^([+＋✎⌑↻←✓·]\s*|\d+\. )(.+)$', dotAll: true);
final _count = RegExp(r'^(.+?) : ([\d\s.,%]+)$');
final _inBrackets = RegExp(r'^(.+) \((\d+)\)$');
final _required = RegExp(r'^(.+) \*$');
final _atHour = RegExp(r'(?<=\d) à (?=\d\d?[:h])');
final _monthOfYear = RegExp(
  r'(?<!\p{L})(\p{L}+)(?= \d{4}(?!\d))',
  unicode: true,
);

/// Les textes faits de morceaux : « Comptes · Création », « Lots : 3 », « Nom * ».
String _translateParts(String text) {
  final sign = _sign.firstMatch(text);
  if (sign != null) return '${sign[1]}${tr(sign[2]!)}';
  for (final separator in const [' · ', ' • ', ' — ']) {
    if (text.contains(separator)) {
      return text.split(separator).map(tr).join(separator);
    }
  }
  final count = _count.firstMatch(text);
  if (count != null) return '${tr(count[1]!)}: ${count[2]}';
  final brackets = _inBrackets.firstMatch(text);
  if (brackets != null) return '${tr(brackets[1]!)} (${brackets[2]})';
  // « Admin Projet, P-UN » : un mot connu, puis un code qu'on ne touche pas.
  final comma = text.indexOf(', ');
  if (comma > 0 && hasEnglish(text.substring(0, comma))) {
    return '${tr(text.substring(0, comma))}${text.substring(comma)}';
  }
  final required = _required.firstMatch(text);
  if (required != null) return '${tr(required[1]!)} *';
  return text
      .replaceAllMapped(
        _monthOfYear,
        (word) => _months[word[1]!.toLowerCase()] ?? word[1]!,
      )
      .replaceAll(_atHour, ' at ');
}

/// Vrai si ce texte a son anglais, au mot près.
bool hasEnglish(String text) =>
    _english.containsKey(text) ||
    englishScreens.containsKey(text) ||
    englishServer.containsKey(text);

/// Tous les textes connus, pour les vérifier dans les tests.
@visibleForTesting
Map<String, String> get allEnglish => {
  ...englishServer,
  ...englishScreens,
  ..._english,
};

/// Le dictionnaire : à gauche le français, à droite l'anglais.
const _english = <String, String>{
  // Dits par les lecteurs d'écran.
  '{}, chargement': '{}, loading',
  ', faite': ', done',
  // Menus.
  'Accueil': 'Home',
  'Assistance': 'Support',
  'Bailleurs et programmes': 'Donors and programs',
  'Commandes': 'Orders',
  'Configuration': 'Configuration',
  'Dispensation': 'Dispensing',
  'Entrées en stock': 'Stock receipts',
  'Entrées': 'Receipts',
  'Formations sanitaires': 'Health facilities',
  'FOSA': 'Facilities',
  'Historique': 'History',
  'Inventaires & commandes': 'Inventories & orders',
  'Inventaires': 'Inventories',
  'Journal des activités': 'Activity log',
  'Journal d’audit': 'Audit log',
  'Débloquer': 'Unlock',
  'Réactiver': 'Reactivate',
  'Débloquer ce compte ?': 'Unlock this account?',
  'Désactiver ce compte ?': 'Disable this account?',
  'Réactiver ce compte ?': 'Reactivate this account?',
  'Désarchiver': 'Unarchive',
  'Désarchiver cette organisation ?': 'Unarchive this organization?',
  'Organisation désarchivée.': 'Organization unarchived.',
  'Aucune organisation archivée.': 'No archived organization.',
  'Liste pas encore chargée': 'List not loaded yet',
  'Cette liste n’est pas encore sur ce téléphone. Connectez-vous à Internet une première fois.':
      'This list is not on this phone yet. Connect to the Internet once.',
  'Archives': 'Archives',
  'Actions': 'Actions',
  'Toutes les actions': 'All actions',
  'Activités suspectes': 'Suspicious activity',
  'Bloqués ou désactivés': 'Locked or disabled',
  'Désactivé': 'Disabled',
  'Aucun compte bloqué': 'No locked account',
  'Bloqué depuis le': 'Locked since',
  'Action enregistrée.': 'Action saved.',
  'Action enregistrée, en attente de synchronisation.':
      'Action saved, waiting for synchronization.',
  'Langue gardée sur ce téléphone seulement : le serveur l’a refusée.':
      'Language kept on this phone only: the server refused it.',
  'Pas d’Internet : la double authentification se règle avec le serveur. Réessayez une fois connecté.':
      'No Internet: two-factor authentication is set with the server. Try again once connected.',
  'Action refusée. Vérifiez la connexion puis réessayez.':
      'Action refused. Check the connection and try again.',
  'Compte bloqué après 5 erreurs': 'Account locked after 5 errors',
  'Plusieurs erreurs de connexion': 'Several failed sign-ins',
  'Connexion réussie après plusieurs erreurs':
      'Successful sign-in after several errors',
  'Une même adresse essaie plusieurs comptes':
      'One address is trying several accounts',
  'Des identifiants qui n’existent pas sont essayés':
      'Usernames that do not exist are being tried',
  'Journal local': 'Local log',
  'Liste': 'List',
  'Listes standards': 'Standard lists',
  'Ma Coordination': 'My Coordination',
  'Mon projet': 'My project',
  'Mon profil': 'My profile',
  'Organisations': 'Organizations',
  'Paramètres du projet': 'Project settings',
  'Paramètres du site': 'Site settings',
  'Paramètres organisation': 'Organization settings',
  'Paramètres': 'Settings',
  'Produits': 'Products',
  'Profil': 'Profile',
  'Projets': 'Projects',
  'Rapports': 'Reports',
  'Sites de dispensation': 'Dispensing sites',
  'Standards & Référentiels': 'Standards & references',
  'Stocks': 'Stocks',
  'Synchronisation': 'Synchronization',
  'Tableau de bord': 'Dashboard',
  'Utilisateurs': 'Users',
  'Plus': 'More',
  'Déconnexion': 'Sign out',

  // Boutons.
  'Ajouter le produit': 'Add product',
  'Ajouter une mission': 'Add a mission',
  'Produits et listes': 'Products and lists',
  'Référentiel': 'References',
  'Listes': 'Lists',
  'Ajouter un produit': 'Add a product',
  'Ajouter une référence': 'Add a reference',
  'Ajouter une liste': 'Add a list',
  'État': 'Status',
  'En service': 'In use',
  'Hors service': 'Not in use',
  'Impossible de charger cette page.': 'This page could not be loaded.',
  'Rien à montrer pour le moment.': 'Nothing to show yet.',
  'Aucun résultat pour cette recherche.': 'No result for this search.',
  'Relié à aucun niveau de soins': 'Not linked to any level of care',
  'Plus de détails': 'More details',
  'Archivés': 'Archived',
  'Modifier': 'Edit',
  'Archiver': 'Archive',
  'Tous': 'All',
  'Type': 'Type',
  'Ajouter': 'Add',
  'Annuler': 'Cancel',
  'Changer mon mot de passe': 'Change my password',
  'Clôturer': 'Close',
  'Compenser': 'Offset',
  'Continuer l’inventaire': 'Continue inventory',
  'Continuer': 'Continue',
  'Créer et associer': 'Create and link',
  'Créer l’organisation': 'Create organization',
  'Créer un compte': 'Create an account',
  'Créer un Admin Projet': 'Create a Project Admin',
  'Admin Projet': 'Project Admin',
  'Non attribué': 'Not assigned',
  'ancienne valeur': 'old value',
  'Organisation / programme de mise en œuvre':
      'Implementing organization / program',
  'Code bailleur': 'Donor code',
  'Code programme du Ministère de la Santé': 'Ministry of Health program code',
  'En attente de synchronisation': 'Waiting to sync',
  'Créer un projet': 'Create a project',
  'Créer': 'Create',
  'Démarrer et geler le stock': 'Start and freeze stock',
  'Démarrer': 'Start',
  'Enregistrer brouillon': 'Save draft',
  'Enregistrer la réception': 'Save receipt',
  'Enregistrer le nouveau mot de passe': 'Save new password',
  'Enregistrer': 'Save',
  'Envoyer le lien': 'Send link',
  'Fermer': 'Close',
  'Prendre la photo': 'Take the photo',
  'Reprendre la photo': 'Retake the photo',
  'Générer les produits': 'Generate products',
  'J’ai déjà un code': 'I already have a code',
  'Missions et projets': 'Missions and projects',
  'Mot de passe oublié ?': 'Forgot password?',
  'Nouveau patient': 'New patient',
  'Nouvelle organisation': 'New organization',
  'Précédent': 'Previous',
  'Publier': 'Publish',
  'Restaurer': 'Restore',
  'Retour à la connexion': 'Back to sign in',
  'Retour': 'Back',
  'Réessayer': 'Try again',
  'Les données de ce téléphone sont verrouillées':
      'The data on this phone is locked',
  'Rien n’a été effacé. Redémarrez le téléphone, puis touchez « Réessayer ».':
      'Nothing was deleted. Restart the phone, then tap “Try again”.',
  'Ne désinstallez pas PharmaCare : le travail pas encore envoyé serait perdu. Si ce message revient, appelez votre responsable.':
      'Do not uninstall PharmaCare: work not sent yet would be lost. If this message comes back, call your manager.',
  'Réinitialiser le mot de passe': 'Reset password',
  'Scanner un code-barres': 'Scan a barcode',
  'Se connecter': 'Sign in',
  'Se déconnecter': 'Sign out',
  'Soumettre': 'Submit',
  'Suivant': 'Next',
  'Valider et créditer le stock': 'Validate and credit stock',
  'Valider la dispensation': 'Validate dispensing',
  'Valider l’ordonnance': 'Validate prescription',
  'Valider': 'Validate',

  // Cases à remplir et connexion.
  'Adresse e-mail ou identifiant': 'Email address or username',
  'Adresse e-mail': 'Email address',
  'Adresse e-mail ou identifiant requis': 'Email address or username required',
  'Mot de passe': 'Password',
  'Mot de passe requis': 'Password required',
  'Mot de passe actuel': 'Current password',
  'Nouveau mot de passe': 'New password',
  'Confirmer le mot de passe': 'Confirm password',
  'Code de réinitialisation': 'Reset code',
  'Bailleur': 'Donor',
  'Ligne': 'Line',
  'Produit': 'Product',
  'Programme': 'Program',
  'Rechercher': 'Search',
  'Code à 6 chiffres': '6-digit code',
  'Code requis': 'Code required',
  'Écrivez le code affiché par votre application d’authentification, ou un code de secours.':
      'Enter the code shown by your authenticator app, or a recovery code.',
  'Trop d’essais. Attendez une minute puis réessayez.':
      'Too many attempts. Wait one minute and try again.',
  'Connexion impossible. Vérifiez le serveur et réessayez.':
      'Unable to sign in. Check the server and try again.',

  // Profil.
  'Prénom': 'First name',
  'Nom': 'Name',
  'Téléphone': 'Phone',
  'Adresse': 'Address',
  'Identifiant': 'Username',
  'Organisation': 'Organization',
  'Coordination': 'Coordination',
  'Non renseigné': 'Not provided',

  // Paramètres.
  'Apparence': 'Appearance',
  'Clair': 'Light',
  'Sombre': 'Dark',
  'Système': 'System',
  '« Système » suit le réglage de votre téléphone.':
      '“System” follows your phone setting.',
  'Langue': 'Language',
  'Langue de l’application': 'Application language',
  'Toute l’application suit ce choix. Les e-mails et les rapports téléchargés restent en français.':
      'The whole app follows this choice. Emails and downloaded reports remain in French.',
  'Langue gardée sur ce téléphone seulement : le serveur n’a pas répondu.':
      'Language saved on this phone only: the server did not respond.',
  'Double authentification': 'Two-factor authentication',
  'Active': 'Active',
  'Inactive': 'Inactive',
  'En plus du mot de passe, un code de votre téléphone est demandé à chaque connexion.':
      'In addition to your password, a code from your phone is requested at each sign-in.',
  'La double authentification est obligatoire. Activez-la pour continuer.':
      'Two-factor authentication is required. Turn it on to continue.',
  'Activer': 'Turn on',
  'Désactiver': 'Turn off',
  'Copier la clé': 'Copy key',
  'Clé copiée.': 'Key copied.',
  '1. Ouvrez votre application d’authentification et ajoutez un compte avec cette clé.':
      '1. Open your authenticator app and add an account with this key.',
  '2. Écrivez ici le code à 6 chiffres qu’elle affiche.':
      '2. Enter the 6-digit code it shows here.',
  'Codes de secours': 'Recovery codes',
  'Notez ces codes sur papier. Chacun sert une seule fois si vous perdez votre téléphone. Ils ne seront plus affichés.':
      'Write these codes down. Each works once if you lose your phone. They will not be shown again.',
  'J’ai noté mes codes': 'I saved my codes',
  'Réseau nécessaire pour ce réglage.':
      'A network connection is needed for this setting.',
  'Action refusée par le serveur.': 'The server refused this action.',

  // Journal d'audit.
  'Aucune action trouvée.': 'No action found.',
  'Le journal se lit avec le réseau. Vérifiez la connexion puis réessayez.':
      'The log needs a network connection. Check it and try again.',
  'Action sensible': 'Sensitive action',
  'Voir plus': 'Show more',
  // Les boutons de droits (mêmes mots que sur le site).
  'Droits des Coordinations': 'Coordination rights',
  'Activez ou désactivez ce que chaque Coordination peut faire. Le changement est immédiat et noté au journal.':
      'Turn on or off what each Coordination can do. The change is immediate and recorded in the log.',
  'Aucune Coordination pour le moment.': 'No Coordination yet.',
  'Choisir…': 'Choose…',
  'Gérer les produits': 'Manage products',
  'Gérer les listes standards et la configuration médicale':
      'Manage standard lists and medical configuration',
  'Gérer les projets': 'Manage projects',
  'Gérer les bailleurs et programmes': 'Manage donors and programmes',
  'Gérer les comptes': 'Manage accounts',
  'Télécharger les rapports': 'Download reports',
  'Activé': 'Enabled',
  'Droit activé.': 'Right enabled.',
  'Droit désactivé.': 'Right disabled.',
  'Droits des Admin Projet': 'Project Admin rights',
  'Activez ou désactivez ce que les Admin Projet de chaque projet peuvent faire. Le changement est immédiat et noté au journal.':
      'Turn on or off what the Project Admins of each project can do. The change is immediate and recorded in the log.',
  'Aucun projet pour le moment.': 'No project yet.',
  'Gérer les FOSA': 'Manage health facilities',
  'Voir les FOSA': 'View health facilities',
  'Gérer les comptes des FOSA': 'Manage health facility accounts',
  'Valider les inventaires': 'Validate inventories',
  'Droits des FOSA': 'Health facility rights',
  'Activez ou désactivez ce que chaque FOSA peut faire. Un droit désactivé l’est pour l’Admin FOSA et tous ses utilisateurs. Le changement est immédiat et noté au journal.':
      'Turn on or off what each health facility can do. A disabled right is disabled for its admin and all its users. The change is immediate and recorded in the log.',
  'Aucune FOSA pour le moment.': 'No health facility yet.',
  'Droits des Agents': 'Agent rights',
  'Activez ou désactivez ce que chaque Agent peut faire. Le réglage vaut pour ce compte seulement. Le changement est immédiat et noté au journal.':
      'Turn on or off what each Agent can do. The setting applies to this account only. The change is immediate and recorded in the log.',
  'Aucun Agent pour le moment.': 'No Agent yet.',
  'Enregistrer les ordonnances': 'Record prescriptions',
  'L’Admin Projet a désactivé ce droit pour toute la FOSA.':
      'The Project Admin has disabled this right for the whole health facility.',
  'Gérer les lots': 'Manage batches',
  'Enregistrer les mouvements de stock': 'Record stock movements',
  'Corriger le stock et mettre en quarantaine': 'Correct stock and quarantine',
  'Enregistrer les entrées en stock': 'Record stock receipts',
  'Dispenser les médicaments': 'Dispense medicines',
  'Gérer les patients': 'Manage patients',
  'Faire les inventaires': 'Carry out inventories',
  'Préparer les commandes': 'Prepare orders',
  'Projet': 'Project',
  'Droits': 'Rights',
  'Désactiver ce droit ?': 'Disable this right?',
  'Sans Internet, le changement attend la prochaine synchronisation.':
      'Without Internet, the change waits for the next synchronization.',
  'En attente d’envoi': 'Waiting to be sent',
  'Les droits n’ont pas pu être chargés.': 'The rights could not be loaded.',
  'Enregistré sur le téléphone. Envoi à la prochaine synchronisation.':
      'Saved on the phone. It will be sent at the next synchronization.',
  'Cette personne perd ce droit tout de suite.':
      'This person loses this right immediately.',
  'Tous ses comptes perdent ce droit tout de suite.':
      'All its accounts lose this right immediately.',
  'Attention : seule votre Coordination pourra encore valider les inventaires de ce projet.':
      'Warning: only your Coordination will still be able to validate the inventories of this project.',
  // Les analyses (lot A5).
  '0 mois': '0 months',
  '1 mois': '1 month',
  '10 mois': '10 months',
  '11 mois': '11 months',
  '12 mois': '12 months',
  '2 mois': '2 months',
  '3 mois': '3 months',
  '4 mois': '4 months',
  '5 mois': '5 months',
  '6 mois': '6 months',
  '7 mois': '7 months',
  '8 mois': '8 months',
  '9 mois': '9 months',
  'Analyses pas encore reçues': 'Analysis not received yet',
  'Arrivée le': 'Arrived on',
  'Aucune remise': 'Nothing dispensed',
  'Calculé le': 'Calculated on',
  'Commande exceptionnelle': 'Exceptional order',
  'Commande suivante à faire depuis': 'Next order overdue by',
  'Connectez-vous une fois à Internet pour garder ces chiffres sur ce téléphone.':
      'Connect to the Internet once to keep these figures on this phone.',
  'Consommation moyenne par mois': 'Average consumption per month',
  'Date de soumission de commande': 'Order submission date',
  'Depuis le': 'Since',
  'Dernière commande :': 'Last order:',
  'Dormant': 'Dormant',
  'Délai de livraison': 'Delivery time',
  'En retard de': 'Late by',
  'En stock': 'In stock',
  'FOSA sans date de livraison :': 'Facilities without a delivery date:',
  'Impossible de charger les analyses.': 'The analysis could not be loaded.',
  'Jours de rupture': 'Days out of stock',
  'Les jours de rupture sont comptés sur les mêmes mois.':
      'Days out of stock are counted over the same months.',
  'Les ruptures et les produits dormants gardent la règle des 3 mois.':
      'Stockouts and dormant products keep the 3-month rule.',
  'Livraison prévue :': 'Expected delivery:',
  'Mois de stock': 'Months of stock',
  'Moyenne calculée sur les mois finis :': 'Average over completed months:',
  'Moyenne pas encore connue': 'Average not known yet',
  'Moyenne pas encore connue :': 'Average not known yet:',
  'Part des dormants dans les produits en stock :':
      'Share of dormant products among products in stock:',
  'Prochaine commande le': 'Next order on',
  'Pré-rupture': 'Low stock',
  'Périment dans les 90 jours :': 'Expire within 90 days:',
  'Périodicité de commande': 'Ordering frequency',
  'Rupture': 'Out of stock',
  'Réessayez plus tard.': 'Try again later.',
  'Sans Internet': 'No Internet',
  'Stock de sécurité': 'Safety stock',
  'Stock par FOSA': 'Stock by facility',
  'Stock par projet': 'Stock by project',
  'Stock utilisable': 'Usable stock',
  'Stock vide': 'Empty stock',
  'Surstock': 'Overstock',
  'Tous les états': 'All statuses',
  'code': '6-digit code',
  'jour': 'day',
  'jours': 'days',
  'À renseigner :': 'To fill in:',
  'à': 'at',
  'Analyses': 'Analysis',
  'Aucun lot ne périme bientôt et aucun n’est à risque.':
      'No batch expires soon and none is at risk.',
  'Aucun lot trouvé': 'No batch found',
  'Aucun lot à surveiller': 'No batch to watch',
  'Aucun produit trouvé': 'No product found',
  'Aucun produit à analyser': 'No product to analyse',
  'Bientôt périmé': 'Expiring soon',
  'Bientôt périmés': 'Expiring soon',
  'Changez ou effacez les filtres.': 'Change or clear the filters.',
  'Commande arrivée': 'Order arrived',
  'Commande en route': 'Order on its way',
  'Commande prévue': 'Planned order',
  'Commandes toujours attendues': 'Orders still expected',
  'Dans les 90 prochains jours': 'Within the next 90 days',
  'Date de commande à renseigner': 'Order date to fill in',
  'Encore en stock': 'Still in stock',
  'Jours restants': 'Days left',
  'Le lot qui périme en premier est utilisé en premier. La quantité à risque est ce qui devrait rester à la date de péremption, avec la consommation moyenne d’aujourd’hui.':
      'The batch that expires first is used first. The quantity at risk is what should be left on the expiry date, at today’s average consumption.',
  'Le stock finira avant la livraison': 'Stock will run out before delivery',
  'Les produits apparaîtront après la première entrée en stock.':
      'Products will appear after the first stock receipt.',
  'Livraison en retard': 'Late delivery',
  'Livraisons en retard': 'Late deliveries',
  'Lot': 'Batch',
  'Lots bientôt périmés': 'Batches expiring soon',
  'Lots à montrer': 'Batches to show',
  'Lots à risque': 'Batches at risk',
  'Lots à risque de péremption': 'Batches at risk of expiring',
  'Mis de côté': 'Set aside',
  'Pas encore connue': 'Not known yet',
  'Plus de stock que nécessaire': 'More stock than needed',
  'Prochaines livraisons': 'Next deliveries',
  'Produit ou code': 'Product or code',
  'Produit, code ou lot': 'Product, code or batch',
  'Produits en pré-rupture': 'Products running low',
  'Produits en rupture': 'Out-of-stock products',
  'Produits remis, plus rien en stock':
      'Dispensed products, nothing left in stock',
  'Pré-ruptures': 'Low stocks',
  'Péremption': 'Expiry',
  'Péremptions': 'Expiries',
  'Période de la moyenne': 'Average period',
  'ONG/Bailleur': 'NGO/Donor',
  'Origine': 'Origin',
  'Origine (ONG/Bailleur)': 'Origin (NGO/Donor)',
  'Toutes les origines': 'All origins',
  'Origine non renseignée': 'Origin not entered',
  'Avec ce filtre, on compte seulement les boîtes de cette origine.':
      'With this filter, only the boxes from this origin are counted.',
  'Un produit peut donc être en rupture ici et rester disponible avec une autre origine.':
      'So a product can be out of stock here and still be available from another origin.',
  'Choisissez l’origine (ONG/Bailleur) de ces boîtes.':
      'Choose the origin (NGO/Donor) of these boxes.',
  'Connectez-vous à Internet pour choisir l’origine.':
      'Connect to the Internet to choose the origin.',
  'Le bailleur du projet manque : demandez à la Coordination de le renseigner.':
      'The project donor is missing: ask the Coordination to enter it.',
  'Quantité': 'Quantity',
  'Quantité à risque': 'Quantity at risk',
  'Ruptures': 'Out of stock',
  'Sans doute pas utilisées à temps': 'Probably not used in time',
  'Stock et livraisons': 'Stock and deliveries',
  'Surstocks': 'Overstocks',
  'Trop de stock pour la date': 'Too much stock for the date',
  'Unités dans ces lots': 'Units in these batches',
  'Unités à risque': 'Units at risk',
  'À risque': 'At risk',
  'Pas encore reçu sur ce téléphone': 'Not received on this phone yet',
  'Sous 90 jours': 'Within 90 days',
};
