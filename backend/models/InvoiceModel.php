<?php
/**
 * SQL for the `invoices` table. Only place that reads/writes it. An invoice is
 * never changed once it is issued.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';

final class InvoiceModel
{
    /**
     * Needs a transaction: the number is built from the new id.
     *
     * @param string $audience 'payer' or 'payee'
     * @return int the new invoice_id
     */
    public static function insert(int $paymentId, string $audience, int $issuedTo, string $totalLkr): int
    {
        $db   = getDbConnection();
        $stmt = $db->prepare(
            'INSERT INTO invoices (payment_id, audience, issued_to, total_lkr) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$paymentId, $audience, $issuedTo, $totalLkr]);
        $invoiceId = (int) $db->lastInsertId();

        $db->prepare("UPDATE invoices SET invoice_no = CONCAT('INV-', LPAD(invoice_id, 6, '0')) WHERE invoice_id = ?")
            ->execute([$invoiceId]);
        return $invoiceId;
    }

    /**
     * One invoice with its payment, both parties and what was rented, but only
     * for the person it was issued to. start_date and end_date are the days this
     * payment was for: an extension moves the end of the rental later, and that
     * must not rewrite the first invoice.
     *
     * @return array<string,mixed>|null
     */
    public static function findIssuedTo(int $invoiceId, int $userId): ?array
    {
        $stmt = getDbConnection()->prepare(
            "SELECT i.invoice_id, i.invoice_no, i.audience, i.total_lkr, i.issued_at,
                    p.order_id, p.purpose, p.base_amount_lkr, p.delivery_fee_lkr, p.deposit_lkr,
                    p.commission_pct, p.commission_lkr, p.status AS payment_status, p.paid_at,
                    p.payhere_payment_id, p.payhere_method, p.rental_id,
                    COALESCE(cu.company_name, pu.full_name) AS payer_name,
                    COALESCE(NULLIF(cu.billing_address, ''), pu.address_line) AS payer_address,
                    COALESCE(rp.business_name, eu.full_name) AS payee_name,
                    COALESCE(rp.business_address, eu.address_line) AS payee_address,
                    r.rental_ref, r.units, r.daily_rate_lkr,
                    COALESCE(ext.original_end_date, r.start_date) AS start_date,
                    COALESCE(ext.requested_end_date,
                             (SELECT ch.original_end_date FROM rental_change_requests ch
                               WHERE ch.rental_id = r.rental_id AND ch.applied_at IS NOT NULL
                               ORDER BY ch.change_request_id LIMIT 1),
                             r.end_date) AS end_date,
                    COALESCE(e.title, j.title) AS title
               FROM invoices i
               JOIN payments p              ON p.payment_id = i.payment_id
               JOIN users pu                ON pu.user_id = p.payer_id
               JOIN users eu                ON eu.user_id = p.payee_id
               LEFT JOIN customers cu       ON cu.user_id = p.payer_id
               LEFT JOIN renting_parties rp ON rp.user_id = p.payee_id
               LEFT JOIN rentals r          ON r.rental_id = p.rental_id
               LEFT JOIN rental_change_requests ext ON ext.change_request_id = p.change_request_id
               LEFT JOIN equipment e        ON e.equipment_id = r.equipment_id
               LEFT JOIN jobs j             ON j.job_id = p.job_id
              WHERE i.invoice_id = :id AND i.issued_to = :user_id"
        );
        $stmt->execute([':id' => $invoiceId, ':user_id' => $userId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }
}
