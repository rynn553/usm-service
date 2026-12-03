-- Translate only the original service catalogue labels; custom labels are left intact.
UPDATE service_types
SET name = CASE
  WHEN id = 1 AND name = 'Pemasangan Sistem Pengoperasian Komputer' THEN 'Computer Operating System Installation'
  WHEN id = 2 AND name = 'Pemasangan Perisian Microsoft Office' THEN 'Microsoft Office Installation'
  WHEN id = 3 AND name = 'Pemasangan Perisian Antivirus/SPSS' THEN 'Antivirus/SPSS Software Installation'
  WHEN id = 4 AND name = 'Perkhidmatan Merungkai Isu Komputer' THEN 'Computer Troubleshooting'
  WHEN id = 5 AND name = 'Perkhidmatan Imbasan dan Pembersihan Virus Komputer' THEN 'Computer Virus Scanning and Removal'
  WHEN id = 6 AND name = 'Perkhidmatan Konfigurasi Wi-Fi' THEN 'Wi-Fi Configuration'
  WHEN id = 7 AND name = 'Perkhidmatan Penukaran/ Pemasangan Perkakasan Komputer' THEN 'Computer Hardware Replacement/Installation'
  ELSE name
END
WHERE (id = 1 AND name = 'Pemasangan Sistem Pengoperasian Komputer')
   OR (id = 2 AND name = 'Pemasangan Perisian Microsoft Office')
   OR (id = 3 AND name = 'Pemasangan Perisian Antivirus/SPSS')
   OR (id = 4 AND name = 'Perkhidmatan Merungkai Isu Komputer')
   OR (id = 5 AND name = 'Perkhidmatan Imbasan dan Pembersihan Virus Komputer')
   OR (id = 6 AND name = 'Perkhidmatan Konfigurasi Wi-Fi')
   OR (id = 7 AND name = 'Perkhidmatan Penukaran/ Pemasangan Perkakasan Komputer');
