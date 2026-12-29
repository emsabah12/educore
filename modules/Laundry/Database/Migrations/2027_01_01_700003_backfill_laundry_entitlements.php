<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Hak mitra untuk tagihan laundry yang sudah lunas sebelum MT-2 terpasang (PRD-014 §7, PRD-015 §7). Aturannya sama
 * dengan InvoicePartners::apply: lunas, santri peserta di bulan itu, berlaku sejak tanggal lunas atau awal bulan tagihan.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            INSERT INTO pt_entitlements (id, tenant_id, partner_id, organization_id, kind, source_id, description, gross, fee, net, available_on, created_at, updated_at)
            SELECT gen_random_uuid(), l.tenant_id, l.partner_id, l.organization_id, 'LAUNDRY', l.invoice_id,
                   left(p.name || ' — ' || i.description, 300), l.tariff, l.fee, l.partner_amount,
                   greatest(l.period, coalesce(
                       (SELECT max(pay.paid_on) FROM fn_payment_allocations a JOIN fn_payments pay ON pay.id = a.payment_id WHERE a.invoice_id = i.id AND pay.status = 'SAH'),
                       i.created_at::date)),
                   now(), now()
            FROM ld_invoice_partners l
            JOIN fn_invoices i ON i.id = l.invoice_id AND i.status = 'LUNAS'
            JOIN ac_enrollments e ON e.id = l.enrollment_id
            JOIN ac_students s ON s.id = e.student_id
            JOIN memberships m ON m.id = s.membership_id
            JOIN persons p ON p.id = m.person_id
            WHERE l.partner_amount > 0
              AND EXISTS (
                  SELECT 1 FROM ld_participants x
                  WHERE x.enrollment_id = l.enrollment_id
                    AND x.start_on < (l.period + interval '1 month')
                    AND (x.end_on IS NULL OR (x.end_on >= l.period AND x.end_on >= x.start_on)))
            ON CONFLICT (tenant_id, kind, source_id) DO NOTHING
            SQL);
    }

    public function down(): void
    {
        // Datanya ikut terhapus bersama tabel pt_entitlements.
    }
};
