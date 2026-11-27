import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from intake import extract, title


def test_signature_supplies_requester_without_repeating_in_summary():
    issue = 'Dri, tolongla remotkan laptopku . Epicornya gak terbuka menunya IP 192.168.55.207'
    fields = extract(issue + '-- Ibu Eka SIG Medan', '75535875059897')
    assert fields == {'name': 'Ibu Eka', 'site': 'SIG Medan', 'summary': issue}
    assert title(fields) == 'Ibu Eka - SIG Medan - ' + issue


def test_saved_and_explicit_report_signatures_are_removed_from_title():
    fields = extract('Ibu Eka - SIG Medan - Laptop error-- Ibu Eka SIG Medan', '')
    assert title(fields) == 'Ibu Eka - SIG Medan - Laptop error'
    assert title({'name': 'Ibu Eka', 'site': 'SIG Medan',
                  'summary': 'Laptop error-- Ibu Eka SIG Medan'}) == title(fields)


def test_issue_mention_of_requester_is_preserved():
    fields = extract('Ibu Eka - SIG Medan - Akun Ibu Eka SIG Medan tidak bisa login', '')
    assert title(fields).endswith('Akun Ibu Eka SIG Medan tidak bisa login')
