# Foto galeri. Satu baris: nama file di galeri/ | Indonesia | Deutsch | English
# Nama file diawali tanggal (TTTT-BB-HH-urutan); galeri menampilkan yang terbaru dulu.
T='''
2026-11-14-04-austria.webp | Pengukuhan PRIM Austria | Amtseinführung der PRIM Österreich | Inauguration of PRIM Austria
2026-11-14-03-austria.webp | Pengukuhan PRIM Austria | Amtseinführung der PRIM Österreich | Inauguration of PRIM Austria
2026-11-14-02-austria.webp | Pengukuhan PRIM Austria | Amtseinführung der PRIM Österreich | Inauguration of PRIM Austria
2026-11-14-01-austria.webp | Pengukuhan PRIM Austria | Amtseinführung der PRIM Österreich | Inauguration of PRIM Austria
2026-11-01-01-pp.webp | Kunjungan ke Pimpinan Pusat Muhammadiyah | Besuch bei der Zentralleitung der Muhammadiyah | Visit to the Muhammadiyah Central Board
2026-01-17-03-foto.webp | Foto bersama | Gruppenfoto | Group photo
2026-01-17-02-makan.webp | Makan bersama | Gemeinsames Essen | Shared meal
2026-01-17-01-makan.webp | Makan bersama | Gemeinsames Essen | Shared meal
2025-04-20-06-heidel.webp | Jalan-jalan bersama di Heidelberg | Gemeinsamer Ausflug nach Heidelberg | Outing together in Heidelberg
2025-04-20-05-neckar.webp | Piknik di tepi sungai Neckar | Picknick am Neckarufer | Picnic on the bank of the Neckar
2025-04-20-04-heidel.webp | Jalan-jalan bersama di Heidelberg | Gemeinsamer Ausflug nach Heidelberg | Outing together in Heidelberg
2025-04-20-03-heidel.webp | Jalan-jalan bersama di Heidelberg | Gemeinsamer Ausflug nach Heidelberg | Outing together in Heidelberg
2025-04-20-02-heidel.webp | Jalan-jalan bersama di Heidelberg | Gemeinsamer Ausflug nach Heidelberg | Outing together in Heidelberg
2025-04-20-01-heidel.webp | Jalan-jalan bersama di Heidelberg | Gemeinsamer Ausflug nach Heidelberg | Outing together in Heidelberg
2025-04-19-03-usai.webp | Foto bersama setelah pengajian | Gruppenfoto nach dem Studienkreis | Group photo after the study circle
2025-04-19-02-usai.webp | Foto bersama setelah pengajian | Gruppenfoto nach dem Studienkreis | Group photo after the study circle
2025-04-19-01-kajian.webp | Kajian bersama | Gemeinsamer Studienkreis | Study circle
2025-03-29-01-taman.webp | Berkumpul bersama di taman | Zusammenkunft im Garten | Gathering in the garden
2023-09-09-01-berlin.webp | Pertemuan di Berlin | Treffen in Berlin | Meeting in Berlin
2023-05-01-04-halaman.webp | Foto bersama di halaman rumah | Gruppenfoto im Garten am Haus | Group photo in the back garden
2023-05-01-03-halaman.webp | Foto bersama di halaman rumah | Gruppenfoto im Garten am Haus | Group photo in the back garden
2023-05-01-02-ramah.webp | Silaturahmi dan ramah tamah | Begegnung und geselliges Beisammensein | Gathering and fellowship
2023-05-01-01-ramah.webp | Silaturahmi dan ramah tamah | Begegnung und geselliges Beisammensein | Gathering and fellowship
2023-04-29-04-hbhf.webp | Halal bihalal dan silaturahmi di Frankfurt | Fest nach dem Ramadan in Frankfurt | Post-Ramadan gathering in Frankfurt
2023-04-29-03-hbhf.webp | Halal bihalal dan silaturahmi di Frankfurt | Fest nach dem Ramadan in Frankfurt | Post-Ramadan gathering in Frankfurt
2023-04-29-02-hbhf.webp | Halal bihalal dan silaturahmi di Frankfurt | Fest nach dem Ramadan in Frankfurt | Post-Ramadan gathering in Frankfurt
2023-04-29-01-hbhf.webp | Halal bihalal dan silaturahmi di Frankfurt | Fest nach dem Ramadan in Frankfurt | Post-Ramadan gathering in Frankfurt
2022-06-14-01-piknik.webp | Piknik bersama di taman | Gemeinsames Picknick im Park | Picnic in the park
2022-06-08-06-hbh.webp | Halal bihalal | Fest nach dem Ramadan | Post-Ramadan gathering
2022-06-08-05-ditib.webp | Kunjungan ke DITIB Center | Besuch im DITIB Center | Visit to the DITIB Center
2022-06-08-04-silat.webp | Silaturahmi bersama | Begegnung in Gemeinschaft | Getting together
2022-06-08-03-shamsi.webp | Bersama Imam Shamsi Ali dalam misi perdamaian di Eropa | Mit Imam Shamsi Ali auf Friedensmission in Europa | With Imam Shamsi Ali on a peace mission to Europe
2022-06-08-02-luar.webp | Foto bersama di luar gedung | Gruppenfoto vor dem Gebäude | Group photo outside the building
2022-06-08-01-pcim.webp | Foto bersama PCIM Jerman Raya | Gruppenfoto der PCIM Jerman Raya | PCIM Jerman Raya group photo
'''
FOTO=[tuple(x.split(' | ')) for x in T.strip().split('\n')]
assert all(len(f)==4 for f in FOTO)
