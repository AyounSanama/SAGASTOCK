# Sauvegardes automatiques (lot S1) : règles

**Acceptées par le porteur le 26/12/2026, copie 2 dans OneDrive.** Codées : voir le journal, lot S1.

## Constat (25/12/2026)

- Les sauvegardes sont faites à la main, dans le même coffre Docker que la base (`/data`). Si le coffre est effacé, la base et ses copies partent ensemble.
- Les disques C, D et G sont un seul disque physique. Une copie sur D ne protège pas d'une panne.
- Les photos d'ordonnances et les logos ne sont dans aucune sauvegarde.
- La base pèse 1,4 Mo : la copier souvent ne coûte presque rien.

## Règles proposées

1. **Quand** : toutes les 4 heures quand PharmaCare tourne, et dès qu'il redémarre si la dernière copie a plus de 4 heures.
2. **Quoi** : la base, les photos d'ordonnances et les logos, ensemble dans un seul fichier.
3. **Où** : copie 1 dans un dossier Windows de cet ordinateur, hors de Docker. Copie 2 sur un autre appareil (à choisir : disque ou clé USB, ou OneDrive).
4. **Combien** : toutes celles des 2 derniers jours, puis une par jour pendant 30 jours, puis une par mois pendant 12 mois. Les plus vieilles sont effacées. Les copies faites à la main ne sont jamais effacées.
5. **Secret** : chaque copie est chiffrée, car elle contient des noms de patients. Le porteur choisit le mot de passe et l'écrit lui-même dans un fichier du serveur. Perdu, il rend les copies illisibles.
6. **Contrôle** : chaque copie est rouverte et vérifiée tout de suite. Une copie mauvaise est signalée et n'efface jamais une bonne.
7. **Alerte** : Sago voit la date de la dernière bonne copie. Message rouge si elle a plus de 24 heures, ou si la copie 2 a plus de 7 jours.
8. **Remise en place** : jamais automatique. Une commande sur le serveur, avec confirmation, qui sauvegarde d'abord la base actuelle. Essayée pour de vrai sur une copie d'essai.

## Hors de ce lot

- Les saisies encore en attente sur un téléphone : elles partent au serveur à la synchronisation.
- Le futur serveur en ligne : mêmes règles, autre endroit pour la copie 2.
