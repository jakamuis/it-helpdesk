"""Transfer WAHA media to GLPI documents with retry-safe ticket linking."""
import hashlib
import json
from urllib.parse import urlsplit

import requests


def attach_media(glpi_url, app_token, session, ticket_id, message_id, media,
                 waha_url, waha_key, timeout):
    headers = {"App-Token": app_token, "Session-Token": session}
    name = "WhatsApp-" + hashlib.sha256(message_id.encode()).hexdigest()
    response = requests.get(f"{glpi_url}/Document", headers=headers,
                            params={"searchText[name]": name}, timeout=timeout)
    response.raise_for_status()
    rows = response.json()
    if not isinstance(rows, list):
        raise ValueError("Invalid GLPI document list")
    document = next((row for row in rows if row.get("name") == name and row.get("filepath")), None)
    if document:
        document_id = document["id"]
    else:
        url = media.get("url")
        base, target = urlsplit(waha_url), urlsplit(url or "")
        if (target.scheme, target.netloc) != (base.scheme, base.netloc):
            raise ValueError("Media URL must belong to configured WAHA server")
        with requests.get(url, headers={"X-Api-Key": waha_key}, stream=True,
                          allow_redirects=False, timeout=timeout) as download:
            download.raise_for_status()
            if download.status_code != 200:
                raise ValueError("WAHA media unavailable")
            content = bytearray()
            for chunk in download.iter_content(65536):
                content.extend(chunk)
                if len(content) > 10 * 1024 * 1024:
                    raise ValueError("WAHA media exceeds 10 MB")
            if not content:
                raise ValueError("WAHA media is empty")
            mime = str(media.get("mimetype") or download.headers.get("Content-Type", "")).split(";")[0]
        extensions = {"image/jpeg": ".jpg", "image/png": ".png", "image/webp": ".webp",
                      "application/pdf": ".pdf", "image/gif": ".gif",
                      "video/mp4": ".mp4", "video/3gpp": ".3gp",
                      "video/quicktime": ".mov", "video/webm": ".webm"}
        if mime not in extensions:
            raise ValueError("Unsupported WAHA attachment type")
        filename = name + extensions[mime]
        response = requests.post(f"{glpi_url}/Document", headers=headers,
            data={"uploadManifest": json.dumps({"input": {"name": name, "_filename": [filename], "_only_if_upload_succeed": True}})},
            files={"filename[0]": (filename, bytes(content), mime)}, timeout=timeout)
        response.raise_for_status()
        document_id = response.json()["id"]
        response = requests.get(f"{glpi_url}/Document/{document_id}", headers=headers, timeout=timeout)
        response.raise_for_status()
        stored = response.json()
        if not stored.get("filename") or not stored.get("filepath"):
            raise ValueError("GLPI created document without storing attachment")
    response = requests.get(f"{glpi_url}/Ticket/{ticket_id}/Document_Item",
                            headers=headers, timeout=timeout)
    response.raise_for_status()
    links = response.json()
    if not isinstance(links, list):
        raise ValueError("Invalid GLPI document links")
    if not any(str(row.get("documents_id")) == str(document_id) for row in links):
        response = requests.post(f"{glpi_url}/Document_Item", headers=headers,
            json={"input": {"documents_id": document_id, "itemtype": "Ticket", "items_id": int(ticket_id)}},
            timeout=timeout)
        response.raise_for_status()
        if not response.json().get("id"):
            raise ValueError("GLPI did not confirm attachment link")
