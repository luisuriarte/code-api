<?php

namespace Modules\OrigenSaludSso\Services;

use App\Customer;
use App\Email;
use Illuminate\Support\Facades\DB;
use Modules\OrigenSaludSso\Exceptions\IdentityConflictException;

/**
 * Resuelve y vincula la identidad (usuario + organización de Origen Salud)
 * con un App\Customer de FreeScout sin duplicar clientes existentes ni
 * mezclar conversaciones entre organizaciones distintas.
 */
class CustomerResolver
{
    /**
     * @param array<string, mixed> $identity Payload devuelto por Origen Salud /api/sso/consume
     * @return array{customer_id: int, org_id: int, user_id: int}
     */
    public function resolveAndSync(array $identity): array
    {
        $user = $identity['user'] ?? [];
        $org = $identity['organization'] ?? [];
        $membership = $identity['membership'] ?? [];

        $origenUserId = (int) ($user['id'] ?? 0);
        $origenOrgId = (int) ($org['id'] ?? 0);
        $email = mb_strtolower(trim((string) ($user['email'] ?? '')));
        $fullName = trim((string) ($user['full_name'] ?? ''));
        $orgCode = trim((string) ($org['code'] ?? ''));
        $orgLegalName = trim((string) ($org['legal_name'] ?? ''));
        $roleCode = trim((string) ($membership['role_code'] ?? 'viewer'));

        if ($origenUserId <= 0 || $origenOrgId <= 0 || $email === '') {
            throw new IdentityConflictException('Identidad SSO incompleta.');
        }

        return DB::transaction(function () use (
            $origenUserId,
            $origenOrgId,
            $email,
            $fullName,
            $orgCode,
            $orgLegalName,
            $roleCode
        ) {
            $existing = DB::table('origen_sso_identities')
                ->where('origen_org_id', $origenOrgId)
                ->where('origen_user_id', $origenUserId)
                ->first();

            $customerId = $existing ? (int) $existing->freescout_customer_id : 0;

            if ($customerId > 0) {
                $customer = Customer::find($customerId);
                if ($customer) {
                    $this->assertCustomerNotLinkedToAnotherOrganization($customerId, $origenOrgId);
                } else {
                    $customerId = 0;
                }
            }

            if ($customerId <= 0) {
                $customer = $this->findExistingCustomerByEmail($email, $origenOrgId);
                if ($customer === null) {
                    $customer = $this->createCustomer($email, $fullName, $orgLegalName);
                }
                $customerId = (int) $customer->id;
                $this->assertCustomerNotLinkedToAnotherOrganization($customerId, $origenOrgId);
            }

            $now = date('Y-m-d H:i:s');
            if ($existing) {
                DB::table('origen_sso_identities')
                    ->where('id', $existing->id)
                    ->update([
                        'origen_org_code' => $orgCode,
                        'origen_org_legal_name' => $orgLegalName,
                        'email' => $email,
                        'freescout_customer_id' => $customerId,
                        'role_code' => $roleCode,
                        'last_login_at' => $now,
                        'updated_at' => $now,
                    ]);
            } else {
                DB::table('origen_sso_identities')->insert([
                    'origen_user_id' => $origenUserId,
                    'origen_org_id' => $origenOrgId,
                    'origen_org_code' => $orgCode,
                    'origen_org_legal_name' => $orgLegalName,
                    'email' => $email,
                    'freescout_customer_id' => $customerId,
                    'role_code' => $roleCode,
                    'last_login_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            return [
                'customer_id' => $customerId,
                'org_id' => $origenOrgId,
                'user_id' => $origenUserId,
            ];
        });
    }

    /**
     * Devuelve todos los freescout_customer_id autorizados para la organización dada.
     *
     * @return array<int, int>
     */
    public function customerIdsForOrganization(int $origenOrgId): array
    {
        return DB::table('origen_sso_identities')
            ->where('origen_org_id', $origenOrgId)
            ->pluck('freescout_customer_id')
            ->map(function ($id) {
                return (int) $id;
            })
            ->unique()
            ->values()
            ->all();
    }

    private function findExistingCustomerByEmail(string $email, int $origenOrgId): ?Customer
    {
        $emailRow = Email::where('email', $email)->first();
        if (!$emailRow || !$emailRow->customer) {
            return null;
        }

        $this->assertCustomerNotLinkedToAnotherOrganization((int) $emailRow->customer_id, $origenOrgId);

        return $emailRow->customer;
    }

    /**
     * Un App\Customer solo puede pertenecer a una organización de Origen Salud.
     * Si ya está vinculado a otra, se rechaza el acceso en lugar de exponer
     * conversaciones ajenas.
     */
    private function assertCustomerNotLinkedToAnotherOrganization(int $customerId, int $origenOrgId): void
    {
        $conflict = DB::table('origen_sso_identities')
            ->where('freescout_customer_id', $customerId)
            ->where('origen_org_id', '<>', $origenOrgId)
            ->exists();

        if ($conflict) {
            throw new IdentityConflictException('El cliente de FreeScout ya pertenece a otra organización.');
        }
    }

    private function createCustomer(string $email, string $fullName, string $orgLegalName): Customer
    {
        $parts = preg_split('/\s+/', $fullName, 2);
        $firstName = trim((string) ($parts[0] ?? 'Cliente'));
        $lastName = trim((string) ($parts[1] ?? ''));

        $customer = Customer::create($email, [
            'first_name' => $firstName !== '' ? $firstName : 'Cliente',
            'last_name' => $lastName,
            'company' => $orgLegalName !== '' ? $orgLegalName : null,
        ]);

        if (!$customer) {
            throw new IdentityConflictException('No se pudo crear el cliente de FreeScout.');
        }

        return $customer;
    }
}
