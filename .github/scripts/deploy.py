#!/usr/bin/env python3
"""Mise en ligne automatique : demande à cPanel (Obambu) de récupérer le commit poussé, puis de le déployer.

Variables d'environnement : CPANEL_TOKEN (secret GitHub), CPANEL_HOST, CPANEL_USER, CPANEL_REPO, GITHUB_SHA, SITE_URL.
"""
import json
import os
import sys
import time
import urllib.parse
import urllib.request

HOST = os.environ.get("CPANEL_HOST", "https://cp3.obambu.com:2083").rstrip("/")
USER = os.environ.get("CPANEL_USER", "skbeauty")
REPO = os.environ.get("CPANEL_REPO", "/home/skbeauty/repositories/sk-beauty")
TOKEN = os.environ.get("CPANEL_TOKEN", "").strip()
SHA = os.environ.get("GITHUB_SHA", "")
SITE = os.environ.get("SITE_URL", "https://www.skbeautysalon.com").rstrip("/")


def fail(msg: str) -> None:
    print(f"::error::{msg}")
    sys.exit(1)


def api(call: str, **params) -> dict:
    url = f"{HOST}/execute/{call}?" + urllib.parse.urlencode(params)
    req = urllib.request.Request(url, headers={"Authorization": f"cpanel {USER}:{TOKEN}"})
    try:
        with urllib.request.urlopen(req, timeout=90) as r:
            data = json.load(r)
    except urllib.error.HTTPError as e:
        fail(f"cPanel a répondu {e.code} à {call} (jeton invalide ou expiré ?)")
    except Exception as e:  # réseau, JSON…
        fail(f"cPanel injoignable pour {call} : {e}")
    if not data.get("status"):
        fail(f"{call} a échoué : {'; '.join(data.get('errors') or ['raison inconnue'])}")
    return data.get("data") or {}


def repo_state() -> dict:
    for r in api("VersionControl/retrieve"):
        if r.get("repository_root") == REPO:
            return r
    fail(f"Dépôt {REPO} introuvable dans cPanel.")


def main() -> None:
    if not TOKEN:
        print("::warning::Secret CPANEL_TOKEN absent : mise en ligne automatique ignorée.")
        return

    print("1/3 Récupération du commit sur le serveur…")
    api("VersionControl/update", repository_root=REPO, branch="main")
    for _ in range(30):
        head = (repo_state().get("last_update") or {}).get("identifier", "")
        if not SHA or head == SHA:
            break
        time.sleep(4)
    else:
        fail(f"Le serveur est resté sur {head[:7]} au lieu de {SHA[:7]}. Fichiers modifiés à la main dans ~/repositories/sk-beauty ?")
    if str(repo_state().get("deployable")) != "1":
        fail("Le dépôt du serveur n'est pas déployable (modifications locales non commitées dans ~/repositories/sk-beauty).")

    print("2/3 Déploiement…")
    dep = api("VersionControlDeployment/create", repository_root=REPO)
    dep_id = str(dep.get("deploy_id", ""))
    for _ in range(45):
        time.sleep(4)
        for d in api("VersionControlDeployment/retrieve"):
            if str(d.get("deploy_id")) != dep_id:
                continue
            ts = d.get("timestamps") or {}
            if ts.get("succeeded"):
                break
            if ts.get("failed") or ts.get("canceled"):
                fail(f"Le déploiement {dep_id} a échoué. Journal sur le serveur : {d.get('log_path', '?')}")
        else:
            continue
        break
    else:
        fail("Le déploiement n'est pas terminé après 3 minutes.")

    print("3/3 Vérification du site…")
    suspended = os.path.exists("SUSPENDU")
    try:
        code = urllib.request.urlopen(SITE + "/?deploy=" + SHA[:7], timeout=30).status
    except urllib.error.HTTPError as e:
        code = e.code
    expected = 503 if suspended else 200
    if code != expected:
        fail(f"{SITE} répond {code}, attendu {expected}{' (site suspendu)' if suspended else ''}.")
    print(f"Site en ligne : {SITE} répond {code}{' — SITE SUSPENDU (fichier SUSPENDU présent)' if suspended else ''}.")


if __name__ == "__main__":
    main()
