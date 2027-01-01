-- 061_add_payment_to_rental_change_requests.sql
-- An approved extension only counts once the customer has paid for it
-- (docs/rental-api-contract.md, B.3), so a request needs a payment deadline and
-- a mark that it took effect.
--
--   pay_by      extension: the end of the day after it was approved. Until then
--               the extra days are held for the customer. NULL for an early
--               return, which has nothing to pay.
--   applied_at  when the rental took the new end date and price: on payment for
--               an extension, on approval for an early return.
--   status      expired   it was not answered before the rental ended, or the
--                         extension was not paid by pay_by. The rental keeps the
--                         end date it had.
--
-- "Waiting for payment" is approved with applied_at NULL. It is not a status.

ALTER TABLE rental_change_requests
    MODIFY COLUMN status ENUM(
                      'pending',
                      'approved',
                      'rejected',
                      'cancelled',
                      'expired'
                  )         NOT NULL DEFAULT 'pending',
    ADD COLUMN pay_by     TIMESTAMP NULL DEFAULT NULL AFTER responded_at,
    ADD COLUMN applied_at TIMESTAMP NULL DEFAULT NULL AFTER pay_by;
