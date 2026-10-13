# Préproduction Velay Consentement sur le VPS MatBlock

Cible : **https://consentement.matblock.com** (préproduction, données fictives uniquement).
État : **configuration locale préparée ; installation distante non effectuée**. Test du 13/10/2026 : la résolution A de `agent.matblock.com` renvoie `51.75.25.71`, tandis que `consentement.matblock.com` est encore introuvable depuis le poste de développement.
Date de décision : 13 octobre 2026.

## 0. Contexte à respecter impérativement

Le VPS MatBlock existant héberge déjà Nginx, `agent.matblock.com`, ETPOS Assistant (écoute locale :8787), et des services Kudora/Hermes. Le dernier état connu, à revérifier avant chaque intervention, était OVH Ubuntu 24.04, SSH utilisateur `ubuntu` port `50500`, IP `51.75.25.71`, avec nftables et filtrage réseau. **Aucun de ces services ne doit être arrêté, reconfiguré ou supprimé.**

Le choix antérieur d'un déploiement **sans Docker** sur ce VPS concernait les autres applications. Le projet Symfony actuel est conçu pour Docker et PostgreSQL 18 ; installer Docker sur ce serveur **n'est pas une opération neutre** (interactions potentielles avec nftables et réseaux, stockage, quotas). **Ne pas installer Docker ni passer en natif sans audit du VPS et validation explicite de la méthode.**

Un déploiement sur VPS personnel n'autorise **aucune donnée réelle de Velay Précision**. Il faudra aussi valider les éventuelles conditions de sous-traitance et l'exploitation avant toute production sur un hébergement professionnel distinct.

## 1. Ce qui a été préparé dans le dépôt

| Fichier | Utilité |
| --- | --- |
| `compose.preprod.yaml` | Compose isolé du développement et de la production, port de l'app `127.0.0.1:8091:80`, SMTP `null://null`, purge interdite |
| `deploy/preprod.env.example` | Modèle non secret des paramètres ; **interdit en exploitation tel quel** |
| `deploy/nginx/consentement.matblock.com.conf.example` | Nouveau virtual host Nginx HTTPS, authentification Basic et reverse proxy local |
| `deploy/scripts/vps_preflight.sh` | Audit **lecture seule** des services, ressources, listeners et outils présents |

Les volumes `velay-consentement-preprod_*` sont distincts grâce au nom de projet Compose. PostgreSQL n'expose aucun port. `APP_ENV=prod` impose les réglages de sécurité Symfony même pour les données fictives. L'app ne possède pas de canal SMTP sortant.

**Interdiction :** ne jamais déployer la préproduction avec `compose.prod.yaml` sur ce VPS (elle publierait les ports 80/443 déjà utilisés par Nginx).

## 2. Préflight d'accès — étape bloquante

Depuis le terminal Mac **hors du pont Hermes limité à la machine locale** :

```bash
ssh -p 50500 ubuntu@51.75.25.71
```

Vérifier l'identité réelle de l'hôte (clé `known_hosts`, empreinte vérifiée avant toute acceptation) et ne transmettre aucune clé privée dans ChatGPT.

Depuis le répertoire local du projet, il est possible d'exécuter directement l'audit **en lecture seule** à travers la session SSH autorisée, sans copier le projet :

```bash
ssh -p 50500 ubuntu@51.75.25.71 'sh -s' < deploy/scripts/vps_preflight.sh
```

Le script affiche uniquement RAM/disque disponibles, ports en écoute, statut Nginx, ETPOS, Kudora, Docker/Compose et les outils présents. **Ne pas supposer que Docker est déjà installé.** Examiner également nftables et les ports 80/443/50500/8787, sans modifier leurs règles.

Critères de poursuite : CPU/RAM/disque suffisants pour PostgreSQL 18 et FrankenPHP, pas de conflit port 8091, méthode de conteneurisation compatible avec le firewall en place, accès aux sauvegardes/rollback, services existants stables.

Si l'installation de Docker risque de modifier nftables ou l'isolation réseau, **s'arrêter** et choisir d'abord une alternative encadrée (conteneurs rootless ou VPS distinct). Ne pas expérimenter sur Kudora.

## 3. DNS MatBlock (non vérifié et non modifié)

Dans la **zone DNS qui fait autorité pour matblock.com** (historiquement des nameservers nsone/Netlify), ajouter ou vérifier :

```text
Type : A
Hôte : consentement
Valeur : 51.75.25.71   # sous réserve que ce soit toujours l'IP du VPS
```

Vérifier le résultat depuis une machine externe :

```bash
dig +short A consentement.matblock.com
dig +short AAAA consentement.matblock.com
```

Ne pas toucher à `agent.matblock.com`, au domaine racine, aux MX ni au DNS de Velay Précision. Supprimer/corriger un AAAA incorrect avant d'activer le certificat, ou configurer IPv6 correctement.

## 4. Publication des fichiers sur le VPS (après audit Docker)

Transférer le projet depuis le Mac, vers **un dossier propre** :

```bash
ssh -p 50500 ubuntu@51.75.25.71 'mkdir -p ~/apps/velay-consentement-preprod'
rsync -av -e 'ssh -p 50500' \
  --exclude '.git/' --exclude '.env*' --exclude 'var/' \
  --exclude 'vendor/' --exclude '.phpunit.cache/' \
  ./ ubuntu@51.75.25.71:~/apps/velay-consentement-preprod/
```

Ne pas utiliser `--delete` sans révision des chemins : cela pourrait effacer des fichiers d'exploitation. Les dumps et secrets doivent rester hors du dépôt.

Créer **sur le VPS uniquement**, avec permissions 600 et **lisible par le compte d'exploitation autorisé à lancer Compose**, un fichier `/etc/velay-consentement/preprod.env` propre à l'application. Y mettre `APP_SECRET` et `DB_PASSWORD` tirés aléatoirement (32 octets minimum, hexadécimal de préférence), `PREPROD_HTTP_PORT=8091`, et `PREPROD_TRUSTED_PROXIES` réglé à l'adresse exacte de la passerelle réseau Docker observée en test. Ne jamais copier `deploy/preprod.env.example` en production sans remplacer les exemples.

## 5. Démarrage conteneurs isolés (après validation de la présence de Docker)

Dans `~/apps/velay-consentement-preprod`, **uniquement sur VPS audité** :

```bash
docker compose --env-file /etc/velay-consentement/preprod.env \
  -f compose.yaml -f compose.preprod.yaml config --quiet

docker compose --env-file /etc/velay-consentement/preprod.env \
  -f compose.yaml -f compose.preprod.yaml up -d --build --wait

docker compose --env-file /etc/velay-consentement/preprod.env \
  -f compose.yaml -f compose.preprod.yaml exec -T app \
  php bin/console doctrine:migrations:migrate --no-interaction
```

**Sécurité impérative :** aucune purge sur des données réelles ; aucune commande `down -v`. Test d'application locale via `curl -i -H 'Host: consentement.matblock.com' http://127.0.0.1:8091/login` (statut attendu 200, avant activation de l'auth Basic extérieure). Vérifier `ss -ltn` : le port 8091 ne doit écouter que sur `127.0.0.1`.

Avec `PREPROD_TRUSTED_PROXIES`, ne faire confiance qu'à l'adresse IP réelle du proxy vue par FrankenPHP. **Ne jamais mettre `0.0.0.0/0`**. Vérifier ensuite depuis la façade HTTPS la détection du schéma, les cookies Secure et l'IP client (fictif).

Créer au besoin un compte admin **fictif/nominatif de test**, jamais réutilisé en production :

```bash
docker compose --env-file /etc/velay-consentement/preprod.env \
  -f compose.yaml -f compose.preprod.yaml exec app \
  php bin/console app:create-admin test-admin@example.invalid
```

Si l'image n'a pas `app:create-admin` compatible, utiliser `app:create-user --role=admin` selon les commandes déjà validées localement. Les mots de passe sont saisis de façon masquée.

## 6. Nginx existant et HTTPS

**Ne pas réinstaller Nginx et ne pas le remplacer par Caddy sur l'hôte.**

1. Préparer un serveur HTTP dédié à `consentement.matblock.com` pour le challenge ACME, sans changer les vhosts existants. Vérifier `nginx -t` avant chaque rechargement.
2. Créer un certificat Let's Encrypt pour ce domaine via certbot **uniquement une fois le DNS correct**. Utiliser le mode webroot ou la méthode déjà en place ; ne pas utiliser `certbot --standalone` (ports déjà occupés).
3. Créer un fichier de mot de passe Nginx spécifique à la préproduction (par exemple `htpasswd -B`, permissions restreintes).
4. Installer le vhost modèle `deploy/nginx/consentement.matblock.com.conf.example`, qui transmet seulement à `127.0.0.1:8091`, désactive le journal d'accès des liens contenant des jetons et rejette les connexions sans authentification Basic.
5. Vérifier `sudo nginx -t` puis **recharger** Nginx (pas l'arrêter). Vérifier immédiatement `agent.matblock.com`, les services ETPOS/Kudora et le SSH 50500.
6. Vérifier l'absence d'accès sans authentification (HTTP 401), le bon certificat, le formulaire fictif et la non-indexation. Ne jamais donner cet accès à de vrais clients.

**Pas de changement DNS, Nginx ou certificat réalisé par cette préparation.**

## 7. Recette et état attendu

- [ ] `consentement.matblock.com` pointe vers le VPS et HTTPS est valide ; **DNS A non résolu au 13 octobre 2026** ;
- [ ] Nginx renvoie HTTP 401 avant authentification Basic, puis une page Symfony valide après authentification ;
- [ ] Le service d'app n'écoute que sur `127.0.0.1:8091` ; PostgreSQL n'a aucun port public ;
- [ ] La base ne contient que des données fictives ;
- [ ] Pas d'envoi réel : `MAILER_DSN=null://null` ; un clic « Envoyer email » doit refuser proprement ;
- [ ] Authentification Symfony, rôle admin/opérateur/auditeur et génération de lien fictif ;
- [ ] Recueil Oui/Non, PDF fictif, téléchargement autorisé et journalisation ;
- [ ] Fiche et panneau « ... » responsive ;
- [ ] Purge désactivée, simulation uniquement ;
- [ ] Aucune dégradation de `agent.matblock.com`, ETPOS, Hermes ou Kudora ;
- [ ] Sauvegarde et restauration à isoler ultérieurement sur données fictives.

## 8. Ce qui manque aujourd'hui

Le pont Hermes connecté à ChatGPT n'autorise actuellement que les opérations locales dans les projets, **pas un terminal SSH sur le VPS**. Le domaine de préproduction n'est pas non plus autorisé pour inspection par l'extension Brave actuellement utilisée. Le contrôle DNS local renvoie **aucune adresse A pour `consentement.matblock.com`** ; vérifier le DNS autoritaire et créer l'enregistrement si absent. Les fichiers ci-dessus sont des **préparatifs**, pas une mise en ligne.

Le schéma Compose fusionné a passé `docker compose config --quiet` : écoute web uniquement `127.0.0.1:8091`, volumes séparés, aucune publication PostgreSQL, emails et purges désactivés. Une tentative de construction d'image sur le Mac **n'a pas abouti**, Docker Desktop ayant retourné une erreur macOS de trousseau/identifiants lors du chargement des métadonnées de l'image FrankenPHP. Cette limitation locale ne permet pas de conclure à une erreur du Dockerfile ni à une réussite du build sur VPS ; la compilation doit être refaite et contrôlée sur le serveur retenu.

**Étape immédiate utile :** obtenir l'inventaire non sensible du VPS et confirmer la méthode de conteneurisation avant d'installer quoi que ce soit. Le déploiement distant peut ensuite être effectué depuis une session SSH autorisée, par l'opérateur.
