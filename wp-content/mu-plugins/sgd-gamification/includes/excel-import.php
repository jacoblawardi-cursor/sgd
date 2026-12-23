<?php
/**
 * SGD Batch Quest Import Engine (Native Excel .xlsx & .csv — Zero External Dependencies)
 *
 * Allows Directors, Admins, and assigned Project Managers to batch-import recurring early-project
 * quests from an Excel (.xlsx) or CSV (.csv) spreadsheet directly inside "Tambah Tugas".
 *
 * Features:
 * - Pure-PHP .xlsx parser using ZipArchive + SimpleXML (shared strings, inline strings, Excel date serials, sparse columns)
 * - Pure-PHP .csv parser with UTF-8 BOM stripping and auto delimiter detection (comma, semicolon, tab)
 * - Pure-PHP real .xlsx template generator (2 sheets: Template_Quests with 8 early-project sample quests + Panduan_Format)
 * - Supports relative day offsets (+0, +2, +5) from a chosen Project Start Date so one Excel template can be reused for every new project!
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Canonical columns for Excel batch quest import.
 */
function sgd_get_quest_import_columns() {
    return [
        'title',
        'quest_level',
        'description',
        'column_name',
        'scheduled_date',
        'deadline',
        'assigned_members',
        'reward_xp',
        'reward_gold',
        'tag',
        'checklist',
    ];
}

/**
 * Flexible header aliases (English & Indonesian) mapped to canonical column names.
 */
function sgd_map_import_header_key( $raw_header ) {
    $norm = strtolower( trim( preg_replace( '/[\s\-]+/', '_', (string) $raw_header ) ) );
    $norm = preg_replace( '/[^a-z0-9_]/', '', $norm );

    $aliases = [
        // title
        'title'            => 'title',
        'judul'            => 'title',
        'judul_tugas'      => 'title',
        'nama_tugas'       => 'title',
        'quest'            => 'title',
        'quest_title'      => 'title',
        'task'             => 'title',
        'task_title'       => 'title',
        'tugas'            => 'title',
        // quest_level
        'quest_level'      => 'quest_level',
        'rank'             => 'quest_level',
        'quest_rank'       => 'quest_level',
        'level'            => 'quest_level',
        'rank_quest'       => 'quest_level',
        'tingkat'          => 'quest_level',
        // description
        'description'      => 'description',
        'deskripsi'        => 'description',
        'instruksi'        => 'description',
        'keterangan'       => 'description',
        'detail'           => 'description',
        'catatan'          => 'description',
        // column_name
        'column_name'      => 'column_name',
        'column'           => 'column_name',
        'kolom'            => 'column_name',
        'status'           => 'column_name',
        // scheduled_date
        'scheduled_date'   => 'scheduled_date',
        'start_date'       => 'scheduled_date',
        'work_date'        => 'scheduled_date',
        'tanggal_kerja'    => 'scheduled_date',
        'tanggal_dikerjakan' => 'scheduled_date',
        'jadwal'           => 'scheduled_date',
        'mulai'            => 'scheduled_date',
        // deadline
        'deadline'         => 'deadline',
        'due_date'         => 'deadline',
        'tenggat'          => 'deadline',
        'tenggat_waktu'    => 'deadline',
        'batas_waktu'      => 'deadline',
        // assigned_members
        'assigned_members' => 'assigned_members',
        'assigned'         => 'assigned_members',
        'assignee'         => 'assigned_members',
        'assignees'        => 'assigned_members',
        'anggota'          => 'assigned_members',
        'pic'              => 'assigned_members',
        'tim'              => 'assigned_members',
        'member'           => 'assigned_members',
        'members'          => 'assigned_members',
        // reward_xp
        'reward_xp'        => 'reward_xp',
        'xp'               => 'reward_xp',
        'hadiah_xp'        => 'reward_xp',
        // reward_gold
        'reward_gold'      => 'reward_gold',
        'gold'             => 'reward_gold',
        'diamonds'         => 'reward_gold',
        'diamond'          => 'reward_gold',
        'reward_diamonds'  => 'reward_gold',
        'hadiah_diamonds'  => 'reward_gold',
        // tag
        'tag'              => 'tag',
        'tags'             => 'tag',
        'label'            => 'tag',
        'labels'           => 'tag',
        'kategori'         => 'tag',
        // checklist
        'checklist'        => 'checklist',
        'ceklist'          => 'checklist',
        'subtask'          => 'checklist',
        'subtasks'         => 'checklist',
        'checklist_items'  => 'checklist',
    ];

    return $aliases[ $norm ] ?? null;
}

/**
 * Default XP & Diamonds reward per Quest Rank when omitted in spreadsheet.
 */
function sgd_get_default_rewards_for_rank( $rank ) {
    $r = function_exists( 'sgd_normalize_quest_rank' )
        ? sgd_normalize_quest_rank( $rank )
        : strtoupper( trim( (string) $rank ) );
    $table = [
        'F' => [ 'xp' => 150,  'gold' => 50 ],
        'E' => [ 'xp' => 220,  'gold' => 75 ],
        'D' => [ 'xp' => 300,  'gold' => 100 ],
        'C' => [ 'xp' => 420,  'gold' => 140 ],
        'B' => [ 'xp' => 550,  'gold' => 180 ],
        'A' => [ 'xp' => 750,  'gold' => 250 ],
        'S' => [ 'xp' => 1000, 'gold' => 400 ],
    ];
    return $table[ $r ] ?? $table['F'];
}

/**
 * Sample early-stage project quests included in downloadable Excel/CSV templates.
 * Uses relative day offsets (+0, +1, +2...) so the template works immediately for any new project!
 */
function sgd_get_quest_import_sample_rows() {
    return [
        [
            'Kick-Off Meeting & Penyerahan Dokumen SPK / Gambar Kerja',
            'C',
            'Koordinasi awal tim proyek, verifikasi gambar DED, dan pembagian area kerja lapangan.',
            'Dikerjakan',
            '+0',
            '+1',
            'manager, teknisi',
            400,
            140,
            'Review',
            'Verifikasi dokumen SPK & gambar DED|Foto notulensi rapat kick-off|Konfirmasi daftar kontak PIC lapangan',
        ],
        [
            'Survey Lokasi, Pengukuran Grid & Titik Bench Mark (BM)',
            'D',
            'Pengukuran batas lahan, elevasi awal, dan pemasangan patok Bench Mark utama.',
            'To do list',
            '+0',
            '+2',
            'teknisi',
            300,
            100,
            'Fitur',
            'Ukur batas lahan & elevasi eksisting|Pasang patok Bench Mark (BM)|Unggah foto dokumentasi pengukuran',
        ],
        [
            'Setup K3 Lapangan, Pagar Pengaman & Papan Informasi Proyek',
            'E',
            'Pemasangan pagar keliling, rambu keselamatan K3, kotak P3K, dan jalur evakuasi.',
            'To do list',
            '+1',
            '+3',
            'teknisi, employee',
            220,
            75,
            'Urgent',
            'Pasang rambu K3 & papan nama proyek|Cek kelengkapan APD & kotak P3K|Foto area pagar pengaman selesai',
        ],
        [
            'Mobilisasi Alat Berat, Direksi Keet & Gudang Material Sementara',
            'C',
            'Persiapan kantor lapangan, akses jalan kerja, dan penyimpanan material awal.',
            'To do list',
            '+1',
            '+4',
            'teknisi',
            420,
            140,
            'Fitur',
            'Siapkan direksi keet & gudang terkunci|Cek daftar serah terima alat kerja|Foto kondisi gudang & alat',
        ],
        [
            'Instalasi Listrik Kerja & Pasokan Air Bersih Sementara',
            'D',
            'Pemasangan panel distribusi kerja (MCB + ELCB) dan jalur air kerja proyek.',
            'To do list',
            '+2',
            '+5',
            'teknisi',
            300,
            100,
            'Optimasi',
            'Pasang panel listrik sementara ber-ELCB|Uji titik air kerja lapangan|Foto panel & label keselamatan',
        ],
        [
            'Pembersihan Lahan (Land Clearing) & Pemasangan Bouwplank',
            'D',
            'Pembersihan vegetasi/puing dan pemasangan bouwplank sesuai as bangunan.',
            'To do list',
            '+2',
            '+6',
            'teknisi, employee',
            320,
            100,
            'Fitur',
            'Area bersih dari puing & hambatan|Bouwplank terpasang rata waterpass|Verifikasi siku as bangunan',
        ],
        [
            'Pengajuan Approval Material Awal & Jadwal Pengiriman Vendor',
            'B',
            'Finalisasi spesifikasi material utama (besi, beton, MEP) dan konfirmasi jadwal PO vendor.',
            'To do list',
            '+3',
            '+7',
            'manager',
            550,
            180,
            'Review',
            'Kumpulkan brosur & sampel material|Persetujuan spesifikasi oleh Direktur|Jadwal kirim vendor batch 1 terkonfirmasi',
        ],
        [
            'Laporan Kemajuan Minggu 1 & Dokumentasi Foto 0% Proyek',
            'F',
            'Rekap progres persiapan minggu pertama beserta foto kondisi 0% dari 4 sudut proyek.',
            'To do list',
            '+5',
            '+7',
            'teknisi',
            150,
            50,
            'Review',
            'Ambil foto 0% dari 4 sudut lokasi|Lengkapi ringkasan progres minggu 1',
        ],
    ];
}

/**
 * Convert Excel column letters (e.g. "A", "B", "AA") to 0-based integer index.
 */
function sgd_excel_col_to_index( $letters ) {
    $letters = strtoupper( preg_replace( '/[^A-Z]/', '', (string) $letters ) );
    $len     = strlen( $letters );
    $index   = 0;
    for ( $i = 0; $i < $len; $i++ ) {
        $index = $index * 26 + ( ord( $letters[ $i ] ) - 64 );
    }
    return max( 0, $index - 1 );
}

/**
 * Convert 0-based integer index to Excel column letters (0 -> "A", 26 -> "AA").
 */
function sgd_index_to_excel_col( $index ) {
    $index = (int) $index;
    $col   = '';
    while ( $index >= 0 ) {
        $col   = chr( ( $index % 26 ) + 65 ) . $col;
        $index = intdiv( $index, 26 ) - 1;
    }
    return $col;
}

/**
 * Convert Excel serial date number (1900 date system) to YYYY-MM-DD or YYYY-MM-DD HH:MM:SS.
 */
function sgd_excel_serial_to_date( $serial ) {
    if ( ! is_numeric( $serial ) ) {
        return null;
    }
    $num = (float) $serial;
    if ( $num < 1 || $num > 2958465 ) {
        return null;
    }
    // Excel 1900 leap-year bug: serial 1 = 1900-01-01, serial > 60 shifts by 1 day -> epoch 1899-12-30
    $days    = (int) floor( $num );
    $frac    = $num - $days;
    $unix_ts = (int) round( ( $days - 25569 ) * 86400 + ( $frac * 86400 ) );
    if ( $frac > 0.0001 ) {
        return gmdate( 'Y-m-d H:i:s', $unix_ts );
    }
    return gmdate( 'Y-m-d', $unix_ts );
}

/**
 * Parse a real Excel (.xlsx) file into an array of rows (each row is an array of string cell values).
 */
function sgd_parse_xlsx_rows( $file_path ) {
    if ( ! class_exists( 'ZipArchive' ) ) {
        return new WP_Error( 'sgd_no_zip', 'Ekstensi PHP ZipArchive tidak tersedia di server untuk membaca file .xlsx. Gunakan format .csv sebagai alternatif.' );
    }
    if ( ! file_exists( $file_path ) ) {
        return new WP_Error( 'sgd_file_unreadable', 'File Excel tidak dapat dibaca.' );
    }

    $zip = new ZipArchive();
    if ( $zip->open( $file_path ) !== true ) {
        return new WP_Error( 'sgd_xlsx_invalid', 'File tidak valid atau rusak. Pastikan file berformat Excel (.xlsx) asli.' );
    }

    // 1. Load Shared Strings (xl/sharedStrings.xml) if present
    $shared_strings = [];
    $ss_xml         = $zip->getFromName( 'xl/sharedStrings.xml' );
    if ( $ss_xml !== false ) {
        $prev_err = libxml_use_internal_errors( true );
        $sx       = simplexml_load_string( $ss_xml );
        libxml_clear_errors();
        libxml_use_internal_errors( $prev_err );
        if ( $sx ) {
            $sx->registerXPathNamespace( 'm', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main' );
            $si_nodes = $sx->xpath( '//m:si' );
            if ( empty( $si_nodes ) ) {
                $si_nodes = $sx->si;
            }
            foreach ( $si_nodes as $si ) {
                if ( isset( $si->t ) ) {
                    $shared_strings[] = (string) $si->t;
                } elseif ( isset( $si->r ) ) {
                    $buf = '';
                    foreach ( $si->r as $run ) {
                        $buf .= (string) $run->t;
                    }
                    $shared_strings[] = $buf;
                } else {
                    $shared_strings[] = (string) $si;
                }
            }
        }
    }

    // 2. Load date style indices from xl/styles.xml so Excel date cells decode accurately
    $date_style_indices = [];
    $styles_xml         = $zip->getFromName( 'xl/styles.xml' );
    if ( $styles_xml !== false ) {
        $prev_err = libxml_use_internal_errors( true );
        $st       = simplexml_load_string( $styles_xml );
        libxml_clear_errors();
        libxml_use_internal_errors( $prev_err );
        if ( $st ) {
            $custom_date_fmts = [];
            if ( isset( $st->numFmts->numFmt ) ) {
                foreach ( $st->numFmts->numFmt as $nf ) {
                    $fid  = (int) ( $nf['numFmtId'] ?? 0 );
                    $code = strtolower( (string) ( $nf['formatCode'] ?? '' ) );
                    // Remove quoted literals and color tokens before checking date tokens
                    $clean_code = preg_replace( '/"[^"]*"|\[[^\]]*\]/', '', $code );
                    if ( preg_match( '/[ymd]/', $clean_code ) ) {
                        $custom_date_fmts[ $fid ] = true;
                    }
                }
            }
            $builtin_date_fmts = [ 14, 15, 16, 17, 18, 19, 20, 21, 22, 45, 46, 47 ];
            if ( isset( $st->cellXfs->xf ) ) {
                $xf_idx = 0;
                foreach ( $st->cellXfs->xf as $xf ) {
                    $fid = (int) ( $xf['numFmtId'] ?? 0 );
                    if ( in_array( $fid, $builtin_date_fmts, true ) || isset( $custom_date_fmts[ $fid ] ) ) {
                        $date_style_indices[ $xf_idx ] = true;
                    }
                    $xf_idx++;
                }
            }
        }
    }

    // 3. Locate first worksheet path
    $sheet_path = 'xl/worksheets/sheet1.xml';
    $wb_xml     = $zip->getFromName( 'xl/workbook.xml' );
    $rels_xml   = $zip->getFromName( 'xl/_rels/workbook.xml.rels' );
    if ( $wb_xml !== false && $rels_xml !== false ) {
        $prev_err = libxml_use_internal_errors( true );
        $wb       = simplexml_load_string( $wb_xml );
        $rels     = simplexml_load_string( $rels_xml );
        libxml_clear_errors();
        libxml_use_internal_errors( $prev_err );
        if ( $wb && $rels ) {
            $rel_map = [];
            foreach ( $rels->Relationship as $rel ) {
                $rel_map[ (string) $rel['Id'] ] = (string) $rel['Target'];
            }
            if ( isset( $wb->sheets->sheet[0] ) ) {
                $r_attrs = $wb->sheets->sheet[0]->attributes( 'http://schemas.openxmlformats.org/officeDocument/2006/relationships' );
                $rid     = isset( $r_attrs['id'] ) ? (string) $r_attrs['id'] : '';
                if ( $rid && isset( $rel_map[ $rid ] ) ) {
                    $target     = ltrim( $rel_map[ $rid ], '/' );
                    $sheet_path = ( strpos( $target, 'xl/' ) === 0 ) ? $target : 'xl/' . $target;
                }
            }
        }
    }

    $sheet_xml = $zip->getFromName( $sheet_path );
    if ( $sheet_xml === false ) {
        $sheet_xml = $zip->getFromName( 'xl/worksheets/sheet1.xml' );
    }
    $zip->close();

    if ( $sheet_xml === false ) {
        return new WP_Error( 'sgd_xlsx_nosheet', 'Worksheet pertama tidak ditemukan di dalam file Excel.' );
    }

    $prev_err = libxml_use_internal_errors( true );
    $sheet    = simplexml_load_string( $sheet_xml );
    libxml_clear_errors();
    libxml_use_internal_errors( $prev_err );

    if ( ! $sheet || ! isset( $sheet->sheetData->row ) ) {
        return [];
    }

    $rows = [];
    foreach ( $sheet->sheetData->row as $row_el ) {
        $row_vals = [];
        $max_col  = -1;
        $seq_col  = 0;

        foreach ( $row_el->c as $cell ) {
            $ref = (string) ( $cell['r'] ?? '' );
            if ( $ref !== '' && preg_match( '/^([A-Z]+)/i', $ref, $m ) ) {
                $col_idx = sgd_excel_col_to_index( $m[1] );
            } else {
                $col_idx = $seq_col;
            }
            $seq_col = $col_idx + 1;
            if ( $col_idx > $max_col ) {
                $max_col = $col_idx;
            }

            $type  = (string) ( $cell['t'] ?? '' );
            $style = isset( $cell['s'] ) ? (int) $cell['s'] : -1;
            $val   = '';

            if ( $type === 's' ) {
                $ss_idx = (int) ( (string) $cell->v );
                $val    = $shared_strings[ $ss_idx ] ?? '';
            } elseif ( $type === 'inlineStr' ) {
                if ( isset( $cell->is->t ) ) {
                    $val = (string) $cell->is->t;
                } elseif ( isset( $cell->is->r ) ) {
                    foreach ( $cell->is->r as $run ) {
                        $val .= (string) $run->t;
                    }
                }
            } elseif ( $type === 'b' ) {
                $val = ( (string) $cell->v === '1' ) ? '1' : '0';
            } elseif ( $type === 'str' || $type === 'e' ) {
                $val = (string) $cell->v;
            } else {
                $raw_v = (string) $cell->v;
                if ( $raw_v !== '' && $style >= 0 && isset( $date_style_indices[ $style ] ) && is_numeric( $raw_v ) ) {
                    $decoded_dt = sgd_excel_serial_to_date( $raw_v );
                    $val        = $decoded_dt !== null ? $decoded_dt : $raw_v;
                } else {
                    $val = $raw_v;
                }
            }

            $row_vals[ $col_idx ] = trim( $val );
        }

        if ( $max_col < 0 ) {
            continue;
        }
        $dense = [];
        $has_any = false;
        for ( $c = 0; $c <= $max_col; $c++ ) {
            $cv = $row_vals[ $c ] ?? '';
            if ( $cv !== '' ) {
                $has_any = true;
            }
            $dense[] = $cv;
        }
        if ( $has_any ) {
            $rows[] = $dense;
        }
    }

    return $rows;
}

/**
 * Parse a CSV file into an array of rows (auto-detects comma, semicolon, or tab delimiter).
 */
function sgd_parse_csv_rows( $file_path ) {
    if ( ! file_exists( $file_path ) ) {
        return new WP_Error( 'sgd_file_unreadable', 'File CSV tidak dapat dibaca.' );
    }

    $fh = fopen( $file_path, 'rb' );
    if ( ! $fh ) {
        return new WP_Error( 'sgd_csv_open', 'Gagal membuka file CSV.' );
    }

    $first_line = fgets( $fh );
    if ( $first_line === false ) {
        fclose( $fh );
        return [];
    }
    // Strip UTF-8 BOM if present
    $first_line = preg_replace( '/^\xEF\xBB\xBF/', '', $first_line );

    // Detect delimiter: semicolon is common in Indonesian Excel CSV exports
    $comma_cnt = substr_count( $first_line, ',' );
    $semi_cnt  = substr_count( $first_line, ';' );
    $tab_cnt   = substr_count( $first_line, "\t" );
    $delim     = ',';
    if ( $semi_cnt > $comma_cnt && $semi_cnt >= $tab_cnt ) {
        $delim = ';';
    } elseif ( $tab_cnt > $comma_cnt && $tab_cnt > $semi_cnt ) {
        $delim = "\t";
    }

    rewind( $fh );
    $rows    = [];
    $is_first = true;
    while ( ( $row = fgetcsv( $fh, 0, $delim ) ) !== false ) {
        if ( $is_first ) {
            $is_first = false;
            if ( isset( $row[0] ) ) {
                $row[0] = preg_replace( '/^\xEF\xBB\xBF/', '', $row[0] );
            }
        }
        $clean   = [];
        $has_any = false;
        foreach ( $row as $cell ) {
            $cv = trim( (string) $cell );
            if ( $cv !== '' ) {
                $has_any = true;
            }
            $clean[] = $cv;
        }
        if ( $has_any ) {
            $rows[] = $clean;
        }
    }
    fclose( $fh );
    return $rows;
}

/**
 * Parse an uploaded .xlsx or .csv file into normalized associative quest rows.
 */
function sgd_parse_quest_import_file( $file_path, $original_filename = '' ) {
    $ext = strtolower( pathinfo( $original_filename ?: $file_path, PATHINFO_EXTENSION ) );
    if ( $ext === 'xlsx' ) {
        $raw_rows = sgd_parse_xlsx_rows( $file_path );
    } elseif ( $ext === 'csv' || $ext === 'txt' ) {
        $raw_rows = sgd_parse_csv_rows( $file_path );
    } else {
        return new WP_Error( 'sgd_unsupported_ext', 'Format file tidak didukung. Unggah file Excel (.xlsx) atau CSV (.csv).' );
    }

    if ( is_wp_error( $raw_rows ) ) {
        return $raw_rows;
    }
    if ( count( $raw_rows ) < 2 ) {
        return new WP_Error( 'sgd_empty_sheet', 'File kosong atau hanya berisi header tanpa baris tugas.' );
    }

    $header_row = $raw_rows[0];
    $col_map    = [];
    foreach ( $header_row as $idx => $h_val ) {
        $mapped = sgd_map_import_header_key( $h_val );
        if ( $mapped !== null && ! isset( $col_map[ $mapped ] ) ) {
            $col_map[ $mapped ] = $idx;
        }
    }

    if ( ! isset( $col_map['title'] ) ) {
        return new WP_Error(
            'sgd_missing_title_col',
            'Kolom wajib "title" (atau "judul" / "nama_tugas") tidak ditemukan di baris header pertama. Silakan unduh Template Excel terlebih dahulu.'
        );
    }

    $parsed = [];
    for ( $r = 1; $r < count( $raw_rows ); $r++ ) {
        $row   = $raw_rows[ $r ];
        $entry = [ '_row_num' => $r + 1 ];
        foreach ( sgd_get_quest_import_columns() as $col_key ) {
            $c_idx            = $col_map[ $col_key ] ?? null;
            $entry[ $col_key ] = ( $c_idx !== null && isset( $row[ $c_idx ] ) ) ? trim( (string) $row[ $c_idx ] ) : '';
        }
        if ( $entry['title'] === '' ) {
            continue;
        }
        $parsed[] = $entry;
    }

    return $parsed;
}

/**
 * Parse a spreadsheet date or relative offset (+0, +2, +5) relative to $base_date_ymd.
 */
function sgd_parse_import_date_value( $raw_val, $base_date_ymd, $as_datetime = false ) {
    $val = trim( (string) $raw_val );
    if ( $val === '' ) {
        return null;
    }

    $base_ts = strtotime( $base_date_ymd ?: date( 'Y-m-d' ) );
    if ( $base_ts === false ) {
        $base_ts = time();
    }

    // Relative offset: +0, +2, +7, -1, or "H+3" / "D+3"
    if ( preg_match( '/^(?:[hd])?([+-]\d+)$/i', $val, $m ) ) {
        $offset_days = (int) $m[1];
        $target_ts   = strtotime( ( $offset_days >= 0 ? '+' : '' ) . $offset_days . ' days', $base_ts );
        return $as_datetime ? date( 'Y-m-d 17:00:00', $target_ts ) : date( 'Y-m-d', $target_ts );
    }

    // Excel serial number passed as plain string (e.g. 46000)
    if ( is_numeric( $val ) && (float) $val > 20000 && (float) $val < 100000 ) {
        $decoded = sgd_excel_serial_to_date( $val );
        if ( $decoded !== null ) {
            if ( $as_datetime ) {
                return strlen( $decoded ) === 10 ? $decoded . ' 17:00:00' : $decoded;
            }
            return substr( $decoded, 0, 10 );
        }
    }

    // DD/MM/YYYY or DD-MM-YYYY format (common in Indonesia)
    if ( preg_match( '/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})(?:\s+(\d{1,2}:\d{2}(?::\d{2})?))?$/', $val, $m ) ) {
        $iso = sprintf( '%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1] );
        if ( $as_datetime ) {
            $time_part = ! empty( $m[4] ) ? $m[4] : '17:00:00';
            if ( strlen( $time_part ) === 5 ) {
                $time_part .= ':00';
            }
            return $iso . ' ' . $time_part;
        }
        return $iso;
    }

    // Standard YYYY-MM-DD or YYYY-MM-DD HH:MM(:SS) or strtotime-parseable string
    $ts = strtotime( $val );
    if ( $ts !== false ) {
        if ( $as_datetime ) {
            // If input has no time component, default to 17:00:00 (end of workday)
            if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $val ) ) {
                return date( 'Y-m-d 17:00:00', $ts );
            }
            return date( 'Y-m-d H:i:s', $ts );
        }
        return date( 'Y-m-d', $ts );
    }

    return null;
}

/**
 * Resolve comma/semicolon-separated assignee tokens (username, email, display name, or user ID) into WP user IDs.
 */
function sgd_resolve_import_assignees( $raw_str, $fallback_ids = [] ) {
    $raw_str = trim( (string) $raw_str );
    if ( $raw_str === '' ) {
        return array_values( array_unique( array_filter( array_map( 'intval', (array) $fallback_ids ) ) ) );
    }

    $tokens = preg_split( '/[,;|]+/', $raw_str );
    $all_u  = get_users( [ 'fields' => [ 'ID', 'user_login', 'user_email', 'display_name' ] ] );
    $by_login = [];
    $by_email = [];
    $by_name  = [];
    $by_id    = [];
    foreach ( (array) $all_u as $u ) {
        $uid = (int) $u->ID;
        $by_id[ $uid ]                                   = $uid;
        $by_login[ strtolower( trim( $u->user_login ) ) ] = $uid;
        $by_email[ strtolower( trim( $u->user_email ) ) ] = $uid;
        $by_name[ strtolower( trim( $u->display_name ) ) ] = $uid;
    }

    $resolved = [];
    foreach ( (array) $tokens as $tok ) {
        $t = trim( ltrim( (string) $tok, '@' ) );
        if ( $t === '' ) {
            continue;
        }
        $tl = strtolower( $t );
        if ( ctype_digit( $t ) && isset( $by_id[ (int) $t ] ) ) {
            $resolved[] = (int) $t;
        } elseif ( isset( $by_login[ $tl ] ) ) {
            $resolved[] = $by_login[ $tl ];
        } elseif ( isset( $by_email[ $tl ] ) ) {
            $resolved[] = $by_email[ $tl ];
        } elseif ( isset( $by_name[ $tl ] ) ) {
            $resolved[] = $by_name[ $tl ];
        } else {
            // Partial display-name match fallback (e.g. "Andi" matches "Andi Pratama (Teknisi)")
            foreach ( $by_name as $dname => $uid ) {
                if ( strpos( $dname, $tl ) !== false ) {
                    $resolved[] = $uid;
                    break;
                }
            }
        }
    }

    $resolved = array_values( array_unique( array_filter( $resolved ) ) );
    if ( empty( $resolved ) ) {
        return array_values( array_unique( array_filter( array_map( 'intval', (array) $fallback_ids ) ) ) );
    }
    return $resolved;
}

/**
 * Batch-insert parsed spreadsheet rows into wp_sgd_quest_tasks for a given team/project.
 */
function sgd_import_quests_from_rows( $rows, $team_id, $created_by, $options = [] ) {
    global $wpdb;
    $team_id    = (int) $team_id;
    $created_by = (int) $created_by;
    if ( $team_id <= 0 || empty( $rows ) ) {
        return [
            'imported'      => 0,
            'skipped'       => 0,
            'total_boss_hp' => 0,
            'task_ids'      => [],
        ];
    }

    $table_tasks     = $wpdb->prefix . 'sgd_quest_tasks';
    $allowed_columns = function_exists( 'sgd_get_allowed_kanban_columns' )
        ? sgd_get_allowed_kanban_columns()
        : [ 'To do list', 'Dikerjakan', 'Submitted', 'Blocked', 'Selesai', 'Batal' ];

    $default_col     = (string) ( $options['default_column'] ?? 'To do list' );
    if ( ! in_array( $default_col, $allowed_columns, true ) ) {
        $default_col = 'To do list';
    }
    $base_date       = ! empty( $options['base_date'] )
        ? substr( sanitize_text_field( $options['base_date'] ), 0, 10 )
        : current_time( 'Y-m-d' );
    $default_members = array_values( array_unique( array_filter( array_map( 'intval', (array) ( $options['default_members'] ?? [] ) ) ) ) );
    if ( empty( $default_members ) ) {
        $default_members = [ $created_by ?: 1 ];
    }

    $tag_map = [
        'fitur'    => [ 'name' => '✨ Fitur', 'color' => '#2ecc71' ],
        'bug'      => [ 'name' => '🐛 Bug', 'color' => '#ff5252' ],
        'ui/ux'    => [ 'name' => '🎨 UI/UX', 'color' => '#a55eea' ],
        'review'   => [ 'name' => '📋 Review', 'color' => '#ffd700' ],
        'urgent'   => [ 'name' => '🔴 Urgent', 'color' => '#ff4444' ],
        'optimasi' => [ 'name' => '⚡ Optimasi', 'color' => '#00e5ff' ],
    ];

    $sort_cache    = [];
    $imported      = 0;
    $skipped       = 0;
    $total_boss_hp = 0;
    $task_ids      = [];
    $now_mysql     = current_time( 'mysql' );

    foreach ( $rows as $idx => $r ) {
        $title = sanitize_text_field( (string) ( $r['title'] ?? '' ) );
        if ( $title === '' ) {
            $skipped++;
            continue;
        }
        if ( strlen( $title ) > 255 ) {
            $title = substr( $title, 0, 255 );
        }

        // Column resolution (case-insensitive)
        $col_raw = trim( (string) ( $r['column_name'] ?? '' ) );
        $col     = $default_col;
        if ( $col_raw !== '' ) {
            foreach ( $allowed_columns as $ac ) {
                if ( strcasecmp( $ac, $col_raw ) === 0 ) {
                    $col = $ac;
                    break;
                }
            }
            if ( strcasecmp( $col_raw, 'todo' ) === 0 || strcasecmp( $col_raw, 'to do' ) === 0 ) {
                $col = 'To do list';
            } elseif ( strcasecmp( $col_raw, 'in progress' ) === 0 || strcasecmp( $col_raw, 'progress' ) === 0 ) {
                $col = 'Dikerjakan';
            }
        }

        if ( ! isset( $sort_cache[ $col ] ) ) {
            $sort_cache[ $col ] = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT MAX(sort_order) FROM `$table_tasks` WHERE team_id = %d AND column_name = %s",
                $team_id, $col
            ) );
        }
        $sort_cache[ $col ]++;

        $rank        = function_exists( 'sgd_normalize_quest_rank' )
            ? sgd_normalize_quest_rank( $r['quest_level'] ?? 'F' )
            : 'F';
        $def_rewards = sgd_get_default_rewards_for_rank( $rank );
        $reward_xp   = ( isset( $r['reward_xp'] ) && $r['reward_xp'] !== '' && is_numeric( $r['reward_xp'] ) )
            ? max( 0, (int) $r['reward_xp'] )
            : $def_rewards['xp'];
        $reward_gold = ( isset( $r['reward_gold'] ) && $r['reward_gold'] !== '' && is_numeric( $r['reward_gold'] ) )
            ? max( 0, (int) $r['reward_gold'] )
            : $def_rewards['gold'];

        $desc_raw = trim( (string) ( $r['description'] ?? '' ) );
        $desc     = $desc_raw !== '' ? wp_kses_post( $desc_raw ) : '';

        $sched_date = sgd_parse_import_date_value( $r['scheduled_date'] ?? '', $base_date, false );
        if ( ! $sched_date ) {
            $sched_date = $base_date;
        }
        $deadline = sgd_parse_import_date_value( $r['deadline'] ?? '', $base_date, true );

        $assignees = sgd_resolve_import_assignees( $r['assigned_members'] ?? '', $default_members );
        $assigned_str = implode( ',', $assignees );

        // Tag / Label
        $labels_json = null;
        $tag_raw     = trim( (string) ( $r['tag'] ?? '' ) );
        if ( $tag_raw !== '' ) {
            $t_lower = strtolower( $tag_raw );
            if ( isset( $tag_map[ $t_lower ] ) ) {
                $labels_json = wp_json_encode( [ $tag_map[ $t_lower ] ] );
            } else {
                $labels_json = wp_json_encode( [ [ 'name' => '🏷️ ' . sanitize_text_field( $tag_raw ), 'color' => '#1F4E3D' ] ] );
            }
        }

        // Checklist (pipe | or semicolon ; or newline separated)
        $checklist_json = null;
        $chk_raw        = trim( (string) ( $r['checklist'] ?? '' ) );
        if ( $chk_raw !== '' ) {
            $parts   = preg_split( '/[|;\r\n]+/', $chk_raw );
            $chk_arr = [];
            foreach ( (array) $parts as $c_i => $part ) {
                $txt = trim( sanitize_text_field( $part ) );
                if ( $txt !== '' ) {
                    $chk_arr[] = [
                        'id'           => 'chk_imp_' . time() . '_' . $idx . '_' . $c_i,
                        'text'         => $txt,
                        'completed'    => false,
                        'completed_by' => null,
                        'completed_at' => null,
                    ];
                }
            }
            if ( ! empty( $chk_arr ) ) {
                $checklist_json = wp_json_encode( $chk_arr );
            }
        }

        $ok = $wpdb->insert( $table_tasks, [
            'team_id'          => $team_id,
            'column_name'      => $col,
            'title'            => $title,
            'icon'             => '',
            'description'      => $desc,
            'deadline'         => $deadline,
            'scheduled_date'   => $sched_date,
            'assigned_members' => $assigned_str,
            'labels'           => $labels_json,
            'checklist'        => $checklist_json,
            'is_secret'        => 0,
            'sort_order'       => $sort_cache[ $col ],
            'quest_level'      => $rank,
            'reward_type'      => 'both',
            'reward_xp'        => $reward_xp,
            'reward_gold'      => $reward_gold,
            'created_by'       => $created_by,
            'created_at'       => $now_mysql,
            'updated_at'       => $now_mysql,
        ] );

        if ( $ok !== false ) {
            $imported++;
            $task_ids[] = (int) $wpdb->insert_id;
            if ( function_exists( 'sgd_get_task_boss_hp' ) ) {
                $total_boss_hp += sgd_get_task_boss_hp( $rank );
            }
        } else {
            $skipped++;
        }
    }

    return [
        'imported'      => $imported,
        'skipped'       => $skipped,
        'total_boss_hp' => $total_boss_hp,
        'task_ids'      => $task_ids,
    ];
}

/**
 * Helper to escape XML cell text safely for .xlsx generation.
 */
function sgd_xlsx_escape_xml( $str ) {
    return htmlspecialchars( (string) $str, ENT_XML1 | ENT_COMPAT, 'UTF-8' );
}

/**
 * Build a worksheet XML string from rows + optional column widths.
 */
function sgd_build_xlsx_sheet_xml( $rows, $col_widths = [], $header_style_idx = 1 ) {
    $xml  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
    $xml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
    if ( ! empty( $col_widths ) ) {
        $xml .= '<cols>';
        foreach ( $col_widths as $idx => $width ) {
            $cnum = $idx + 1;
            $xml .= '<col min="' . $cnum . '" max="' . $cnum . '" width="' . (float) $width . '" customWidth="1"/>';
        }
        $xml .= '</cols>';
    }
    $xml .= '<sheetData>';
    foreach ( $rows as $r_idx => $row ) {
        $r_num = $r_idx + 1;
        $xml  .= '<row r="' . $r_num . '"' . ( $r_idx === 0 ? ' ht="24" customHeight="1"' : '' ) . '>';
        foreach ( $row as $c_idx => $val ) {
            $ref   = sgd_index_to_excel_col( $c_idx ) . $r_num;
            $style = ( $r_idx === 0 ) ? ' s="' . (int) $header_style_idx . '"' : ' s="2"';
            if ( $r_idx > 0 && ( is_int( $val ) || is_float( $val ) ) ) {
                $xml .= '<c r="' . $ref . '"' . $style . '><v>' . $val . '</v></c>';
            } else {
                $xml .= '<c r="' . $ref . '" t="inlineStr"' . $style . '><is><t>' . sgd_xlsx_escape_xml( $val ) . '</t></is></c>';
            }
        }
        $xml .= '</row>';
    }
    $xml .= '</sheetData></worksheet>';
    return $xml;
}

/**
 * Generate a real, standards-compliant Excel (.xlsx) template with 2 sheets:
 *   1. Template_Quests — Ready-to-edit header + 8 sample early-project quests
 *   2. Panduan_Format  — Column documentation, Rank S–F HP scale, and relative date guide
 *
 * Returns the file path to the created .xlsx file (or WP_Error if ZipArchive is unavailable).
 */
function sgd_generate_quest_template_xlsx( $dest_path = null ) {
    if ( ! class_exists( 'ZipArchive' ) ) {
        return new WP_Error( 'sgd_no_zip', 'ZipArchive tidak tersedia.' );
    }

    if ( ! $dest_path ) {
        $dest_path = tempnam( sys_get_temp_dir(), 'sgd_tpl_' ) . '.xlsx';
    }

    $sheet1_rows = array_merge(
        [ sgd_get_quest_import_columns() ],
        sgd_get_quest_import_sample_rows()
    );
    $sheet1_widths = [ 46, 13, 52, 14, 16, 18, 22, 12, 13, 13, 54 ];

    $sheet2_rows = [
        [ 'Kolom', 'Wajib?', 'Format / Nilai Valid', 'Keterangan' ],
        [ 'title', 'YA', 'Teks (maks 255 karakter)', 'Judul quest / tugas proyek.' ],
        [ 'quest_level', 'Tidak (default F)', 'S, A, B, C, D, E, F', 'Rank S=+2000 Boss HP (-50 HP/hari), A=+1200 (-40/hari), B=+800 (-30/hari), C=+550 (-20/hari), D=+350 (-15/hari), E=+200 (-10/hari), F=+100 (-5/hari).' ],
        [ 'description', 'Tidak', 'Teks bebas', 'Instruksi detail pekerjaan atau syarat foto bukti.' ],
        [ 'column_name', 'Tidak (default To do list)', 'To do list / Dikerjakan', 'Kolom awal di papan Kanban / Project Manager.' ],
        [ 'scheduled_date', 'Tidak (default Base Date)', 'YYYY-MM-DD atau +0, +1, +3', 'Tanggal mulai kerja. Gunakan +N agar otomatis menyesuaikan Tanggal Mulai Proyek baru!' ],
        [ 'deadline', 'Tidak', 'YYYY-MM-DD HH:MM atau +2, +5', 'Batas waktu (jam default 17:00 jika pakai +N atau tanggal saja). Lewat deadline = HP user berkurang harian.' ],
        [ 'assigned_members', 'Tidak (default form)', 'Username / Email / Nama (pisah koma)', 'Contoh: teknisi, employee. Jika kosong, memakai anggota default yang dipilih di form import.' ],
        [ 'reward_xp', 'Tidak (otomatis by Rank)', 'Angka (contoh: 300)', 'Hadiah XP. Jika kosong, diisi otomatis sesuai Quest Rank.' ],
        [ 'reward_gold', 'Tidak (otomatis by Rank)', 'Angka (contoh: 100)', 'Hadiah Diamonds. Jika kosong, diisi otomatis sesuai Quest Rank.' ],
        [ 'tag', 'Tidak', 'Fitur / Bug / UI/UX / Review / Urgent / Optimasi', 'Label kategori tugas (bisa juga teks kustom).' ],
        [ 'checklist', 'Tidak', 'Pisahkan dengan tanda | (pipe)', 'Contoh: Cek titik BM|Foto patok batas|Upload berita acara.' ],
    ];
    $sheet2_widths = [ 20, 24, 38, 68 ];

    $content_types = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
        . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
        . '<Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
        . '</Types>';

    $root_rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '</Relationships>';

    $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets>'
        . '<sheet name="Template_Quests" sheetId="1" r:id="rId1"/>'
        . '<sheet name="Panduan_Format" sheetId="2" r:id="rId2"/>'
        . '</sheets>'
        . '</workbook>';

    $wb_rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
        . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/>'
        . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
        . '</Relationships>';

    // Styles: 0 = default, 1 = SGD Forest Green header (#1F4E3D + bold white), 2 = wrapped body cell
    $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<fonts count="2">'
        . '<font><sz val="10"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
        . '</fonts>'
        . '<fills count="3">'
        . '<fill><patternFill patternType="none"/></fill>'
        . '<fill><patternFill patternType="gray125"/></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FF1F4E3D"/><bgColor indexed="64"/></patternFill></fill>'
        . '</fills>'
        . '<borders count="2">'
        . '<border><left/><right/><top/><bottom/><diagonal/></border>'
        . '<border>'
        . '<left style="thin"><color rgb="FFDCD3C1"/></left>'
        . '<right style="thin"><color rgb="FFDCD3C1"/></right>'
        . '<top style="thin"><color rgb="FFDCD3C1"/></top>'
        . '<bottom style="thin"><color rgb="FFDCD3C1"/></bottom>'
        . '<diagonal/>'
        . '</border>'
        . '</borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="3">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>'
        . '</cellXfs>'
        . '</styleSheet>';

    $zip = new ZipArchive();
    if ( $zip->open( $dest_path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) !== true ) {
        return new WP_Error( 'sgd_xlsx_create', 'Gagal membuat file template Excel (.xlsx).' );
    }

    $zip->addFromString( '[Content_Types].xml', $content_types );
    $zip->addFromString( '_rels/.rels', $root_rels );
    $zip->addFromString( 'xl/workbook.xml', $workbook );
    $zip->addFromString( 'xl/_rels/workbook.xml.rels', $wb_rels );
    $zip->addFromString( 'xl/styles.xml', $styles );
    $zip->addFromString( 'xl/worksheets/sheet1.xml', sgd_build_xlsx_sheet_xml( $sheet1_rows, $sheet1_widths, 1 ) );
    $zip->addFromString( 'xl/worksheets/sheet2.xml', sgd_build_xlsx_sheet_xml( $sheet2_rows, $sheet2_widths, 1 ) );
    $zip->close();

    return $dest_path;
}

/**
 * Stream downloadable Excel (.xlsx) or CSV (.csv) template to browser.
 */
function sgd_stream_quest_import_template( $format = 'xlsx' ) {
    $format = strtolower( trim( (string) $format ) );
    if ( $format === 'csv' || ! class_exists( 'ZipArchive' ) ) {
        nocache_headers();
        header( 'Content-Type: text/csv; charset=UTF-8' );
        header( 'Content-Disposition: attachment; filename="sgd-template-early-quests.csv"' );
        echo "\xEF\xBB\xBF"; // UTF-8 BOM so Excel opens Indonesian text cleanly
        $out = fopen( 'php://output', 'wb' );
        fputcsv( $out, sgd_get_quest_import_columns() );
        foreach ( sgd_get_quest_import_sample_rows() as $r ) {
            fputcsv( $out, $r );
        }
        fclose( $out );
        exit;
    }

    $tmp = sgd_generate_quest_template_xlsx();
    if ( is_wp_error( $tmp ) || ! file_exists( $tmp ) ) {
        sgd_stream_quest_import_template( 'csv' );
        return;
    }

    nocache_headers();
    header( 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' );
    header( 'Content-Disposition: attachment; filename="sgd-template-early-quests.xlsx"' );
    header( 'Content-Length: ' . filesize( $tmp ) );
    readfile( $tmp );
    @unlink( $tmp );
    exit;
}
