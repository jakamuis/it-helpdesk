# Identitas tiket WhatsApp

Pada 19 November 2026, middleware server `192.168.1.189` dialihkan dari token
akun pribadi `jaka` (ID 9) ke akun layanan `it-helpdesk` (ID 27), dengan nama
tampilan **IT Helpdesk**. Akun layanan memakai profil Technician pada entitas
root dengan akses rekursif. Akun pribadi dan atribusi tiket lama tidak diubah.

Token hanya disimpan di `/home/glpiusr/wa-glpi/.env` dengan mode 600.
Salinan environment sebelumnya berada di direktori privat
`/home/glpiusr/wa-glpi/backups/it-helpdesk-account-20261119-140416/`.
Jangan menyalin token server ke konfigurasi laptop atau repositori.

Service `wa-glpi` telah direstart dan berstatus active. Verifikasi API
`getFullSession` menunjukkan pengguna ID 27 dengan profil Technician;
pembacaan tiket #543 dan follow-up berhasil. Tidak membuat tiket uji atau
mengubah atribusi tiket historis. Sesi WAHA tetap `default`, berstatus WORKING.

Log retry untuk tiket #10, #284, dan #289 berkaitan dengan tiket yang sudah
berada di Trash; jangan memulihkannya sebagai bagian dari perubahan akun ini.

Integrasi Zabbix media type 34 (`GLPI Tickets - IT Helpdesk`) juga dialihkan
ke token akun ID 27 pada 19 November 2026. Pembacaan ulang API Zabbix
memverifikasi token baru tersimpan dan media tetap aktif. Script tidak berubah;
action 7 tetap aktif dengan filter severity >= High. Backup konfigurasi media
lama berada di direktori privat server
`/home/glpiusr/wa-glpi/backups/zabbix-service-account-20261119-150230/`.
Tidak membuat event atau tiket uji. Atribusi pembuat, pembaruan terakhir, dan
follow-up recovery tiket #569 dikoreksi ke ID 27 dengan backup sebelumnya.
