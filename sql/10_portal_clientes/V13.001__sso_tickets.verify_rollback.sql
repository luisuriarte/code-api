-- V13.001__sso_tickets.verify_rollback.sql
BEGIN;

SELECT count(*) AS tablas_restantes
  FROM information_schema.tables
 WHERE table_schema = 'os_customer'
   AND table_name IN ('sso_ticket', 'sso_nonce');

COMMIT;
