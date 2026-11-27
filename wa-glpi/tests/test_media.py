from unittest.mock import MagicMock, patch
import pytest
from media import attach_media


def response(data):
    result = MagicMock()
    result.json.return_value = data
    return result


@pytest.mark.parametrize("mime,extension", [
    ("image/jpeg", ".jpg"), ("video/mp4", ".mp4"),
    ("video/3gpp", ".3gp"), ("video/quicktime", ".mov"), ("video/webm", ".webm"),
])
def test_upload_and_link_document(mime, extension):
    download = response(None)
    download.status_code = 200
    download.iter_content.return_value = [b'image bytes']
    download.__enter__.return_value = download
    with patch('media.requests.get', side_effect=[response([]), download, response({"filename": "test" + extension, "filepath": "stored/file"}), response([])]), patch(
        'media.requests.post', side_effect=[response({'id': 12}), response({'id': 13})]
    ) as post:
        attach_media('http://glpi/api', 'app', 'session', 10, 'msg',
                     {'url': 'http://waha/file' + extension, 'mimetype': mime},
                     'http://waha', 'key', 5)
    uploaded = post.call_args_list[0].kwargs['files']['filename[0]']
    assert uploaded[0].endswith(extension)
    assert uploaded[1] == b'image bytes'
    assert uploaded[2] == mime
    assert post.call_args.kwargs['json']['input'] == {
        'documents_id': 12, 'itemtype': 'Ticket', 'items_id': 10}


def test_existing_document_and_link_are_not_duplicated():
    import hashlib
    name = 'WhatsApp-' + hashlib.sha256(b'msg').hexdigest()
    with patch('media.requests.get', side_effect=[response([{'id': 12, 'name': name, 'filepath': 'stored/file'}]),
                                                 response([{'documents_id': 12}])]), patch('media.requests.post') as post:
        attach_media('http://glpi/api', 'app', 'session', 10, 'msg', {}, 'http://waha', 'key', 5)
    post.assert_not_called()


def test_foreign_media_url_does_not_receive_waha_credentials():
    with patch('media.requests.get', return_value=response([])) as get:
        with pytest.raises(ValueError, match='configured WAHA'):
            attach_media('http://glpi/api', 'app', 'session', 10, 'msg',
                         {'url': 'http://other/file.jpg'}, 'http://waha', 'key', 5)
    assert get.call_count == 1


def test_glpi_document_without_file_is_not_linked():
    download = response(None)
    download.status_code = 200
    download.iter_content.return_value = [b'video bytes']
    download.__enter__.return_value = download
    with patch('media.requests.get', side_effect=[response([]), download,
                                                 response({'filename': None, 'filepath': None})]), patch(
        'media.requests.post', return_value=response({'id': 12})
    ) as post:
        with pytest.raises(ValueError, match='without storing attachment'):
            attach_media('http://glpi/api', 'app', 'session', 10, 'msg',
                         {'url': 'http://waha/test.mp4', 'mimetype': 'video/mp4'},
                         'http://waha', 'key', 5)
    assert post.call_count == 1
    import json
    manifest = json.loads(post.call_args.kwargs['data']['uploadManifest'])
    assert manifest['input']['_only_if_upload_succeed'] is True
