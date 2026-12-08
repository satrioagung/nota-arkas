<?php

namespace App\Services\Arkas;

use App\Models\ArkasBudget;
use App\Models\ArkasLedgerEntry;
use App\Models\Institution;
use Illuminate\Support\Facades\DB;

class ArkasLedgerSyncService
{
    public function __construct(
        private readonly ArkasSourceReader $reader,
    ) {}

    /**
     * Sinkronisasi data buku kas & anggaran (BKU, BKU Bank/Tunai/Pajak, SPTJM, K7)
     * dari database ARKAS ke tabel lokal secara idempoten per lembaga.
     *
     * @return array{budgets_count: int, entries_count: int}
     */
    public function syncFromFile(string $sourcePath, Institution $institution, ?int $academicYear = null): array
    {
        $ledgerData = $this->reader->readLedgerData($sourcePath, $academicYear);
        $school = $ledgerData['school'] ?? [];
        $penjabByYear = $ledgerData['penjab_by_year'] ?? [];
        $wilayah = $ledgerData['wilayah'] ?? [];
        $budgets = $ledgerData['budgets'] ?? [];
        $entries = $ledgerData['entries'] ?? [];

        if ($budgets === [] && $entries === []) {
            return ['budgets_count' => 0, 'entries_count' => 0];
        }

        return DB::transaction(function () use (
            $institution,
            $school,
            $penjabByYear,
            $wilayah,
            $budgets,
            $entries,
            $academicYear,
        ): array {
            $budgetIdMap = [];

            foreach ($budgets as $budgetRow) {
                $year = (int) $budgetRow['tahun_anggaran'];
                $penjab = $penjabByYear[$year] ?? [];

                $budget = ArkasBudget::query()->updateOrCreate(
                    [
                        'institution_id' => $institution->id,
                        'source_anggaran_id' => $budgetRow['source_anggaran_id'],
                    ],
                    [
                        'tahun_anggaran' => $year,
                        'id_ref_sumber_dana' => $budgetRow['id_ref_sumber_dana'],
                        'sumber_dana_kode' => $budgetRow['sumber_dana_kode'],
                        'sumber_dana_name' => $budgetRow['sumber_dana_name'],
                        'pagu_jumlah' => $budgetRow['pagu_jumlah'],
                        'is_approve' => $budgetRow['is_approve'],
                        'is_aktif' => $budgetRow['is_aktif'],
                        'is_revisi' => $budgetRow['is_revisi'],
                        'principal_name' => $penjab['ks'] ?? $school['kepsek'] ?? $institution->principal_name,
                        'principal_nip' => $penjab['nip_ks'] ?? $school['nip_kepsek'] ?? $institution->principal_nip,
                        'treasurer_name' => $penjab['bendahara'] ?? $school['bendahara'] ?? $institution->treasurer_name,
                        'treasurer_nip' => $penjab['nip_bendahara'] ?? $school['nip_bendahara'] ?? $institution->treasurer_nip,
                        'wilayah_desa' => $wilayah['desa'] ?? null,
                        'wilayah_kecamatan' => $wilayah['kecamatan'] ?? null,
                        'wilayah_kabupaten' => $wilayah['kabupaten'] ?? null,
                        'wilayah_provinsi' => $wilayah['provinsi'] ?? null,
                        'aktivasi_periods' => $budgetRow['aktivasi_periods'],
                    ]
                );

                $budgetIdMap[$budgetRow['source_anggaran_id']] = $budget->id;
            }

            // Hapus entri lama pada cakupan tahun/anggaran yang sedang disinkronkan agar soft-delete di ARKAS ikut terhapus.
            $deleteQuery = ArkasLedgerEntry::query()->where('institution_id', $institution->id);
            if ($academicYear !== null) {
                $deleteQuery->where('tahun_anggaran', $academicYear);
            } else {
                $syncedYears = array_values(array_unique(array_map(
                    static fn (array $b): int => (int) $b['tahun_anggaran'],
                    $budgets
                )));
                if ($syncedYears !== []) {
                    $deleteQuery->whereIn('tahun_anggaran', $syncedYears);
                }
            }
            $deleteQuery->delete();

            $now = now();
            $insertRows = [];

            foreach ($entries as $entry) {
                $budgetId = $budgetIdMap[$entry['source_anggaran_id']] ?? null;
                if ($budgetId === null) {
                    continue;
                }

                $insertRows[] = [
                    'institution_id' => $institution->id,
                    'arkas_budget_id' => $budgetId,
                    'source_anggaran_id' => $entry['source_anggaran_id'],
                    'tahun_anggaran' => $entry['tahun_anggaran'],
                    'bulan' => $entry['bulan'],
                    'id_ref_bku' => $entry['id_ref_bku'],
                    'kode_bku' => $entry['kode_bku'],
                    'tanggal_transaksi' => $entry['tanggal_transaksi'],
                    'kode_kegiatan' => $entry['kode_kegiatan'],
                    'nama_kegiatan' => $entry['nama_kegiatan'],
                    'snp_kode' => $entry['snp_kode'],
                    'snp_nama' => $entry['snp_nama'],
                    'sub_program_kode' => $entry['sub_program_kode'],
                    'sub_program_nama' => $entry['sub_program_nama'],
                    'kode_rekening' => $entry['kode_rekening'],
                    'nama_rekening' => $entry['nama_rekening'],
                    'no_bukti' => $entry['no_bukti'],
                    'uraian' => $entry['uraian'],
                    'saldo' => $entry['saldo'],
                    'is_ppn' => $entry['is_ppn'],
                    'is_pph_21' => $entry['is_pph_21'],
                    'is_pph_22' => $entry['is_pph_22'],
                    'is_pph_23' => $entry['is_pph_23'],
                    'is_pph_4' => $entry['is_pph_4'],
                    'is_sspd' => $entry['is_sspd'],
                    'source_kas_umum_id' => $entry['source_kas_umum_id'],
                    'parent_id_kas_umum' => $entry['parent_id_kas_umum'],
                    'source_create_date' => $entry['source_create_date'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($insertRows, 200) as $chunk) {
                ArkasLedgerEntry::query()->insert($chunk);
            }

            return [
                'budgets_count' => count($budgetIdMap),
                'entries_count' => count($insertRows),
            ];
        });
    }
}
