# Artificial Inquiries - Exercice 10.a

## Room for Improvement

### Task

- Task ID : Z7
- Type : Email
- Modèle utilisé : ChatGPT

### Problèmes rencontrés

La réponse était compréhensible, mais elle était assez générale et ne
prenait pas suffisamment en compte certains détails de la situation.
J'ai dû modifier certaines parties avant de pouvoir utiliser le résultat.

### Pourquoi ?

Le prompt ne donnait probablement pas assez de contexte sur la situation,
le destinataire et le ton attendu. Le modèle a donc produit une réponse
assez générale.

### Ce qui pourrait être amélioré

Il faudrait donner plus de contexte dans le prompt et préciser le
destinataire, la situation et le ton souhaité.

### Diagramme

Le diagramme de classes de l'exercice est disponible dans le fichier
`diagram_class.md`.

---

## L'application

**Lien :** https://danilblm.github.io/ArtificialInquiries_10.a/response.html

L'exercice papier est transformé en application web : les réponses sont
enregistrées dans la base Omeka S commune du cours
(https://humanum-p8.fr/omk_artificialinquiries), avec le vocabulaire commun `artinq`.
L'interface est disponible en **français** et en **anglais** (bouton FR / EN en haut).

### Données manipulées

| Classe (vocabulaire commun) | Anglais | Modèle de ressource |
|---|---|---|
| `artinq:Tache` | Task | Artificial Inquiries – Tâche |
| `artinq:LLM` | Language model | Artificial Inquiries – Modèle de langage (LLM) |
| `artinq:Prompt` | Prompt | Artificial Inquiries – Prompt |
| `artinq:ReponseLLM` | LLM output | Artificial Inquiries – Réponse d'un LLM |

Chaque item créé par l'application est relié à l'item « Exercice 10.a »
(`artinq:porteSur`) : seuls ces items sont affichés. Les modèles sont dans
le dossier `resource-template/`.

### Se connecter

| Méthode | Droits |
|---|---|
| **Local** : email du compte Omeka + clé API (`key_identity`, `key_credential`) | Lecture et écriture |
| **CAS Paris 8** | Lecture et écriture : chacun crée, modifie et supprime **ses propres items** (sans clé personnelle) |
| **GitHub**, **Google** | Écriture si le compte est autorisé sur la passerelle, sinon lecture seule |
| **Continuer en lecture seule** | Lecture seule |

Les clés API se créent dans Omeka : *Utilisateurs → ton compte → onglet « Clés API »*.
L'email sert à reconnaître tes items : chacun ne peut **modifier ou supprimer
que ses propres items**.

### Tester le CRUD

1. Se connecter en **Local** avec son email Omeka et sa clé API.
2. **Create** : choisir un onglet (Tâche, LLM, Prompt, Réponse LLM) → « + Nouveau » → remplir → « Créer ».
3. **Read** : l'item apparaît dans la liste.
4. **Update** : « Modifier » → changer un champ → « Enregistrer ».
5. **Delete** : « Supprimer » → confirmer.

### L'enquête

À la connexion, l'application :
- retrouve ou crée le **participant** (`artinq:Participant`) à partir du compte
  de connexion (`foaf:account` et `foaf:accountServiceHomepage`, par exemple « danilblm - GitHub »,
  ou l'email du compte Omeka avec « Omeka S » pour une connexion locale ; un participant déjà créé avec
  le numéro du compte Omeka, comme dans d'autres applications, est aussi retrouvé).
  Il faut donc se connecter de la même façon dans toutes les applications pour retrouver la même enquête ;
- permet de **choisir ou créer une enquête** (`artinq:Enquete`, reliée au participant par `artinq:hasParticipant`) ;
- affiche **tous les exercices**, faits ou à faire pour l'enquête en cours, avec un lien vers chacun
  (le lien transmet `?enquete=` et `?participant=`).

Un exercice est compté comme fait dès qu'un item rattaché à l'enquête (`dcterms:isPartOf`) porte
sur lui (`artinq:porteSur`) : une passation, ou une réponse reliée directement comme dans d'autres exercices.
La langue est transmise d'un exercice à l'autre avec `?lang=fr` ou `?lang=en`.

Quand un item est créé, l'exercice 10.a est marqué comme fait : une **passation**
(`artinq:Passation`) est créée, qui porte sur l'exercice (`artinq:porteSur`), est réalisée
par le participant (`artinq:realiseePar`) et rattachée à l'enquête (`dcterms:isPartOf`).

**Exercices liés** (`dcterms:relation` sur l'item « Exercice 10.a ») : l'exercice 10.a est relié
aux **15 autres exercices** de l'enquête, pour que tous les exercices soient connectés entre eux.
Les exercices 9 et 12 n'ont pas encore de page en ligne : ils restent reliés dans la base, mais ne sont
pas affichés dans le tableau de l'enquête.
Les liens les plus directs :
- **6.c** (« What's on the Line? ») et **9** (« Weighing the Evidence ») : la consigne de
  l'exercice 10a demande de relire le travail fait dans ces deux exercices (vademecum, p. 72) ;
- **2.a** : les tâches analysées viennent de l'exercice 02 (« Harvesting Tasks ») ;
- **7.b** et **8** : le choix des modèles et les réponses des LLM du bloc Benchmarking.

### Architecture

```
response.html (GitHub Pages) → omk.php (alwaysdata) → API Omeka S commune
                             → auth.php (alwaysdata) → GitHub / Google / CAS Paris 8
                             → write.php (alwaysdata) → API Omeka S (écriture des visiteurs CAS)
```

- **`omk.php`** (relais) : la base commune n'envoie pas d'en-tête CORS, la page
  ne peut donc pas l'appeler directement. Le relais, hébergé sur alwaysdata,
  transmet les requêtes à l'API Omeka et autorise uniquement la page de l'exercice.
- **`auth.php`** (passerelle d'authentification, dossier `auth/`) : vérifie l'identité
  auprès de GitHub, Google ou du CAS, puis renvoie la clé Omeka si le compte est
  autorisé. Pour un compte CAS sans clé, elle renvoie un **jeton signé** (valable 8 h) à la place.
- **`write.php`** (écriture des visiteurs CAS) : vérifie le jeton, puis crée, modifie ou supprime
  l'item avec une clé Omeka qui reste sur le serveur. Chaque item créé reçoit `dcterms:creator`
  (par exemple « login - CAS paris 8 ») : un visiteur ne peut modifier ou supprimer que les items
  dont il est le créateur, et seulement dans les classes de l'exercice et de l'enquête.

Les secrets sont dans `config.php`, sur le serveur uniquement (modèle : `auth/config.example.php`).
