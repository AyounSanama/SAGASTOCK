# Signature de l'application Android

La signature prouve que l'application vient bien de nous. Un téléphone refuse
une mise à jour signée avec une autre clé.

## À savoir avant de commencer

- **Une seule clé pour toute la vie de l'application.** Si elle est perdue, les
  téléphones ne pourront plus recevoir de mise à jour : il faudra désinstaller
  puis réinstaller, et les données non synchronisées seront perdues.
- La clé et ses mots de passe ne vont **jamais** dans Git, un e-mail ou une
  conversation. Garder deux copies dans deux endroits sûrs.
- Les téléphones qui ont déjà une version d'essai devront la désinstaller avant
  d'installer la première version de production. **Synchroniser avant.**

## Étape 1 — Créer la clé (une seule fois)

À lancer par le porteur, qui choisit lui-même les mots de passe. `keytool` est
fourni avec Java (Android Studio l'installe aussi).

```powershell
keytool -genkeypair -v -keystore "$HOME\pharmacare-production.jks" -storetype PKCS12 -keyalg RSA -keysize 4096 -validity 10000 -alias pharmacare
```

## Étape 2 — Dire où est la clé

Copier `mobile/android/key.properties.modele` sous le nom
`mobile/android/key.properties`, puis le remplir. Ce fichier est ignoré par Git.

## Étape 3 — Fabriquer la version de production

Dans le dossier `mobile` :

```powershell
flutter build apk --release --split-per-abi --dart-define=APP_ENV=production
```

## Ce que fait le projet tout seul

| Version | Sans la clé | Avec la clé |
|---|---|---|
| Essai (`APP_ENV` différent de `production`) | Signature d'essai | Vraie signature |
| Production | **Fabrication refusée** | Vraie signature |
