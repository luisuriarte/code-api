-- V13.001__sso_tickets.verify.sql
BEGIN;

SELECT count(*) AS tablas_presentes
  FROM information_schema.tables
 WHERE table_schema = 'os_customer'
   AND table_name IN ('sso_ticket', 'sso_nonce');

SELECT table_name, column_name
  FROM information_schema.columns
 WHERE table_schema = 'os_customer'
   AND table_name IN ('sso_ticket', 'sso_nonce')
 ORDER BY table_name, ordinal_position;

COMMIT;
