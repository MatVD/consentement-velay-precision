# Déploiement de préproduction — VPS MatBlock réinstallé, FrankenPHP seul

Décision du 13 octobre 2026 : **FrankenPHP/Caddy est l'unique serveur HTTP et HTTPS pour la préproduction comme pour la future production**. Aucun Nginx ni reverse proxy frontal.

Cible de préproduction : https://consentement.matblock.com

Production distincte (non concernée ici) : https://consentement.velay-precision.fr
Statut : **fichiers préparés et validés localement, aucune réinstallation du VPS, aucune mise en ligne**.

## 0. Autorisation et précautions avant effacement

L'utilisateur a indiqué qu'il était possible de **supprimer tous les services et données** de son VPS personnel. L'option retenue est une **réinstallation complète du système depuis le panneau OVHcloud**, et non des commandes `rm -rf` sur le système en fonctionnement.

**Effets de la réinstallation :** disparition de Nginx, `agent.matblock.com`, ETPOS Assistant, Kudora, Hermes, bases de données, conteneurs et volumes éventuels, certificats, fichiers, comptes et configurations locales du serveur. Les données externes ou sauvegardées ne sont pas effacées automatiquement ; vérifier leur périmètre séparément.

**Portes à franchir avant de lancer la réinstallation :**
1. Confirmer la liste des données/services à perdre et, le cas échéant, leur sauvegarde hors du VPS ; une sauvegarde OVH ponctuelle ou un snapshot vérifié peut faciliter le retour arrière, mais ne doit pas être supposé disponible.
2. Confirmer l'identité du VPS dans OVHcloud, l'IP publique après réinstallation, le droit d'administration et la méthode d'accès de secours (console OVH/KVM).
3. Confirmer que toutes les applications et tiers dépendant de l'ancien VPS peuvent être définitivement interrompus et que les anciens sous-domaines pourront cesser de répondre.
4. Conserver les clés SSH du poste de travail, mais supprimer l'ancienne empreinte de `known_hosts` **uniquement après vérification de la nouvelle empreinte du serveur**.
5. Ne jamais committer de secrets, dump PostgreSQL, PDF client ou mot de passe.

**Important :** ChatGPT/Hermes ne disposent pas actuellement d'accès SSH au VPS ni de privilège pour demander une réinstallation OVH. **Aucun effacement distant n'a été exécuté.**

## 1. Installation neuve et réseau

- Réinstaller, après les vérifications ci-dessus, une image Linux LTS maintenue (par exemple Ubuntu 24.04 LTS) sur le VPS depuis OVHcloud.
- Se connecter via les paramètres **fournis après réinstallation**. Le port SSH personnalisé **50500** pourrait ne plus être configuré ; commencer avec le port prévu par la nouvelle image, et modifier le port seulement après avoir testé l'accès de secours.
- Mettre à jour les paquets, sécuriser SSH par clé, restreindre les utilisateurs sudo, configurer le pare-feu et l'horloge.
- Ouvrir **80/tcp**, **443/tcp** et, éventuellement, **443/udp** (HTTP/3), plus le port SSH choisi et restreint. Bloquer toute exposition publique de PostgreSQL **5432**.
- Installer Docker Engine et Docker Compose depuis les sources officielles après contrôle du système. Le daemon Docker peut adapter les règles iptables/nftables : **revérifier le pare-feu après installation**, et ne pas exposer le socket Docker.
- Vérifier RAM/disque et l'absence de listeners préexistants sur 80/443. Le fichier `deploy/scripts/vps_preflight.sh` propose un audit **en lecture seule**.
- Éviter les services supplémentaires : pas de Nginx, Apache ni Certbot autonome. **Caddy intégré à FrankenPHP gère directement TLS et le renouvellement des certificats**.

Références : https://frankenphp.dev/fr/docs/production/ et https://docs.docker.com/engine/install/ubuntu/

## 2. DNS et HTTPS

Créer dans la zone DNS autoritaire de `matblock.com` :

| Type | Nom | Valeur |
| --- | --- | --- |
| A | consentement | Adresse IPv4 publique **vérifiée après la réinstallation** |

Ne pas figer l'ancienne IP `51.75.25.71` sans l'avoir revérifiée. Un enregistrement AAAA ne doit être présent que si IPv6 est réellement configuré et accessible sur le nouveau serveur. Ne pas changer les MX du domaine.

Contrôles :

```bash
dig +short A consentement.matblock.com
dig +short AAAA consentement.matblock.com
```

Le domaine doit pointer vers le bon VPS, et les ports 80/443 doivent être joignables depuis Internet pour que Caddy puisse obtenir automatiquement le certificat HTTPS. Le volume `caddy_data` conserve les certificats ; ne jamais le supprimer lors d'une mise à jour habituelle.

## 3. Architecture Docker — aucun reverse proxy

```text
HTTPS https://consentement.matblock.com
          |
     VPS MatBlock neuf
          |
  TCP 80 / TCP+UDP 443
          |
  FrankenPHP + Caddy (TLS automatique + Basic Auth)
          |
  Symfony 7.4 / PHP 8.5
          |
  Réseau Docker interne
          |
   PostgreSQL 18 (aucun port public)
```

Fichiers :
- `compose.yaml` : services et volumes persistants, aucun port PostgreSQL ;
- `compose.preprod.yaml` : projet distinct `velay-consentement-preprod`, accès direct sur 80/443, environnement de sécurité Symfony `prod`, `MAILER_DSN=null://null`, purge inactive ; option Symfony Runtime `APP_RUNTIME_OPTIONS={"disable_dotenv":true}` pour utiliser les variables injectées par Docker Compose **sans fichier `/app/.env`** ;
- `deploy/caddy/Caddyfile.preprod` : site, HTTPS automatique, **authentification HTTP Basic dans Caddy**, politique `Referrer-Policy: no-referrer`, PHP ;
- `deploy/preprod.env.example` : liste des variables nécessaires, **ne pas utiliser telle quelle**.

Pour la production future, `compose.prod.yaml` utilise également 80/443 directement, et `docker/frankenphp/Caddyfile` assure le traitement des requêtes. La prod aura son VPS, ses DNS, ses volumes et ses secrets, **sans mutualisation avec la préproduction**.

Ne pas activer de journal d'accès Caddy contenant des chemins complets `/c/<token>` : ces liens représentent des secrets d'accès.

## 4. Préparer le code sur le VPS

Après initialisation du nouveau VPS, copier seulement les fichiers applicatifs versionnés dans un dossier isolé tel que `/srv/velay-consentement`, sans fichier `.env`, donnée locale, `var/`, `.git` de développement, mot de passe ou archive. Le dépôt Git ne doit jamais devenir un dépôt public contenant des données d'exploitation.

L'image applicative est construite depuis le `Dockerfile` du projet ; son contenu comprend Symfony et les assets EasyAdmin. La version PHP et les dépendances Composer sont actuellement figées par `composer.lock` ; les images Docker devront être verrouillées par digest avant un déploiement de production.

Le compte d'exploitation doit pouvoir lire les fichiers de l'application et les paramètres de lancement, mais les secrets doivent rester lisibles par le seul compte habilité.

## 5. Secrets hors Git et protection de l'environnement de test

Créer un fichier protégé sur le VPS : `/etc/velay-consentement/preprod.env`, permissions `0600`, lisible par le compte d'exploitation autorisé.

Paramètres attendus : `APP_ENV=prod`, `APP_SECRET` (secret aléatoire), `DB_PASSWORD` (mot de passe aléatoire long), `PREPROD_BASIC_AUTH_USER` et `PREPROD_BASIC_AUTH_HASH`.

Pour générer un secret : privilégier un générateur sécurisé local (par exemple `openssl rand -hex 32`) et le stocker hors du dépôt. Pour protéger la préproduction, **Caddy exige un mot de passe haché**, généré avec `caddy hash-password` (saisie interactive ou depuis stdin, sans mot de passe visible dans l'historique du shell).

**Important :** placer le hachage bcrypt entre **apostrophes simples** dans le fichier env pour préserver les signes `$` pendant l'interpolation Docker Compose. Ne jamais utiliser le hachage fictif du modèle.

Un accès Basic Auth **s'ajoute** à l'authentification Symfony (il ne la remplace pas). N'utiliser que des comptes et clients de démonstration, aucune copie de la base réelle.

## 6. Démarrage après contrôle

Depuis le dossier applicatif sur le VPS, avec les fichiers et secrets réellement préparés :

```bash
docker compose --env-file /etc/velay-consentement/preprod.env \
  -f compose.yaml -f compose.preprod.yaml config --quiet

docker compose --env-file /etc/velay-consentement/preprod.env \
  -f compose.yaml -f compose.preprod.yaml up -d --build --wait

docker compose --env-file /etc/velay-consentement/preprod.env \
  -f compose.yaml -f compose.preprod.yaml exec -T app \
  php bin/console doctrine:migrations:migrate --no-interaction
```

Attention : **ne pas utiliser `down -v`** ensuite, car cela supprimerait les volumes de PostgreSQL, justificatifs et certificats. Le lancement de préproduction ne doit pas activer `VELAY_RETENTION_PURGE_ENABLED=1`.

### Correctif du 13 octobre 2026 — fichier `/app/.env` absent

Lors du premier déploiement, `doctrine:migrations:migrate` a échoué : `Symfony\\Component\\Dotenv\\Exception\\PathException: Unable to read the "/app/.env" environment file`.

Cause : l'image Docker exclut volontairement les fichiers `.env` (protection des secrets), mais Symfony Runtime cherchait toujours `/app/.env`. Le correctif configure `APP_RUNTIME_OPTIONS='{"disable_dotenv":true}'` dans **`compose.preprod.yaml` et `compose.prod.yaml`**. Symfony s'appuie uniquement sur les variables déjà transmises au processus par Compose. **Ne jamais copier le fichier `/etc/velay-consentement/preprod.env` dans l'image ni créer un `.env` contenant les secrets.**

Pour corriger une préproduction **déjà démarrée** :

Depuis le Mac, dans le dossier du projet local :

```bash
scp compose.preprod.yaml ubuntu@51.75.25.71:~/apps/velay-consentement-preprod/compose.preprod.yaml
```

Sur le VPS (dans `~/apps/velay-consentement-preprod`) :

```bash
sudo docker compose --env-file /etc/velay-consentement/preprod.env \\
  -f compose.yaml -f compose.preprod.yaml config --quiet

# Recrée UNIQUEMENT le conteneur de l'application pour appliquer la variable.
# Conserve le conteneur PostgreSQL et tous les volumes persistants.
sudo docker compose --env-file /etc/velay-consentement/preprod.env \\
  -f compose.yaml -f compose.preprod.yaml up -d --no-deps --no-build app

sudo docker compose --env-file /etc/velay-consentement/preprod.env \\
  -f compose.yaml -f compose.preprod.yaml exec -T app php bin/console about

sudo docker compose --env-file /etc/velay-consentement/preprod.env \\
  -f compose.yaml -f compose.preprod.yaml exec -T app \\
  php bin/console doctrine:migrations:migrate --no-interaction
```

Vérifier ensuite `php bin/console doctrine:schema:validate` et l'accès HTTPS. Le conteneur `app` peut être marqué *healthy* alors que le bootstrap de Symfony est défaillant : une validation CLI et HTTP est donc nécessaire.

L'interface doit être disponible à `https://consentement.matblock.com` après validation du DNS et émission du certificat. Aucun proxy intermédiaire ni port web `8091` n'est prévu.

## 7. Recette minimale avant annonce de disponibilité

- [ ] Résolution DNS depuis l'extérieur et certificat Caddy valide.
- [ ] Redirection HTTP vers HTTPS ; Caddy répond 401 aux visiteurs sans identifiant Basic.
- [ ] Après Basic Auth, page Symfony de connexion ; cookies Secure, en-têtes et restrictions valides.
- [ ] Ports publics **80/443 uniquement** pour le web ; PostgreSQL sans exposition 5432.
- [ ] Aucune copie client réelle ; base ne contenant que des données fictives.
- [ ] Génération de lien fictif, formulaire Oui/Non, PDF, historique et clôture fonctionnels.
- [ ] Panneau latéral « ... » conforme sur mobile et desktop.
- [ ] Les tentatives d'envoi utilisent le transport `null://null` : **aucun email réel n'est transmis**. Attention : ce transport peut faire croire à l'application que l'envoi a réussi ; les scénarios doivent être clairement identifiés comme des simulations.
- [ ] Suppressions irréversibles **désactivées**.
- [ ] Sauvegarde et restauration fictives vérifiées ; surveillance et dossier d'exploitation documentés.
- [ ] Respect des critères de `docs/phase4/02_RECETTE_GO_NO_GO.md`.

## 8. Accès nécessaires pour poursuivre

Le pont Hermes connecté n'a **pas d'accès SSH distant** : il permet uniquement la préparation et les tests de la codebase locale. L'accès OVHcloud pour réinstaller le VPS et l'accès à la zone DNS doivent être fournis/utilisés **par le propriétaire du serveur**. Ne partager ni clé SSH privée, ni jeton OVH, ni secret dans la conversation.

**Statut :** architecture FrankenPHP seule préparée, mais **réinstallation, configuration serveur, DNS, build distant et recette HTTPS restent à réaliser**.
