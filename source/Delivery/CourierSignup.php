<?php

declare(strict_types=1);

namespace Source\Delivery;

use PDO;
use Source\Core\Connect;
use Source\Support\ValidationError;

/**
 * Inscrição do entregador, feita no aplicativo: dados, fotos dos documentos e envio para a equipe.
 * draft (incompleta) → pending (em análise) → approved ou rejected. Recusada, a pessoa corrige e envia de novo. Quem aprova é o CMS.
 */
final class CourierSignup
{
    public const VEHICLES = ['moto' => 'Moto', 'bicicleta' => 'Bicicleta', 'carro' => 'Carro'];
    public const DOCUMENTS = ['selfie' => 'Foto do rosto', 'license' => 'Foto da CNH', 'vehicle' => 'Foto do veículo'];
    private const EDITABLE = ['draft', 'rejected'];
    private const MAX_BYTES = 8 * 1024 * 1024;

    private PDO $db;

    public function __construct(private int $userId, ?PDO $pdo = null)
    {
        $this->db = $pdo ?? Connect::getInstance();
    }

    public function courier(): ?object
    {
        $stmt = $this->db->prepare('SELECT * FROM couriers WHERE user_id = :u');
        $stmt->execute(['u' => $this->userId]);
        return $stmt->fetch() ?: null;
    }

    /** Cidades com loja ativa: só nelas existe corrida. @return list<string> */
    public function cities(): array
    {
        return $this->db->query("SELECT DISTINCT s.city FROM stores s JOIN tenants t ON t.id = s.tenant_id AND t.status IN ('trial', 'active') WHERE s.status = 'active' AND s.city IS NOT NULL ORDER BY s.city")->fetchAll(PDO::FETCH_COLUMN);
    }

    public function save(array $input): void
    {
        $courier = $this->editable();
        $text = static fn(string $k, int $max): string => mb_substr(trim((string)($input[$k] ?? '')), 0, $max);
        $vehicle = $text('vehicle', 20);
        if (!isset(self::VEHICLES[$vehicle])) {
            throw new ValidationError('Escolha moto, bicicleta ou carro.');
        }
        $city = $text('city', 80);
        if (!in_array($city, $this->cities(), true)) {
            throw new ValidationError('Escolha uma cidade da lista.');
        }
        $cpf = digits($input['document'] ?? '');
        if (!self::validCpf($cpf)) {
            throw new ValidationError('Confira o CPF.');
        }
        $birth = self::date($input['birth_date'] ?? '') ?? throw new ValidationError('Confira a data de nascimento.');
        if ($birth > new \DateTimeImmutable('-18 years') || $birth < new \DateTimeImmutable('-100 years')) {
            throw new ValidationError('Para entregar pelo Hunger é preciso ter 18 anos ou mais.');
        }
        $plate = $license = $expires = null;
        if ($vehicle !== 'bicicleta') {
            $plate = strtoupper((string)preg_replace('/[^A-Za-z0-9]/', '', $text('plate', 10)));
            if (!preg_match('/^[A-Z]{3}\d[A-Z0-9]\d{2}$/', $plate)) {
                throw new ValidationError('Confira a placa do veículo.');
            }
            $license = digits($input['license_number'] ?? '');
            if (strlen($license) !== 11) {
                throw new ValidationError('O número de registro da CNH tem 11 dígitos.');
            }
            $expiresOn = self::date($input['license_expires_on'] ?? '') ?? throw new ValidationError('Confira a validade da CNH.');
            if ($expiresOn < new \DateTimeImmutable('today')) {
                throw new ValidationError('A CNH está vencida.');
            }
            $expires = $expiresOn->format('Y-m-d');
        }
        $row = ['vehicle' => $vehicle, 'city' => $city, 'document' => $cpf, 'birth_date' => $birth->format('Y-m-d'), 'plate' => $plate,
            'license_number' => $license, 'license_expires_on' => $expires, 'pix_key' => $text('pix_key', 120) ?: null];
        try {
            if ($courier === null) {
                $row += ['user_id' => $this->userId, 'status' => 'draft'];
                $this->db->prepare('INSERT INTO couriers (' . implode(',', array_keys($row)) . ') VALUES (:' . implode(',:', array_keys($row)) . ')')->execute($row);
            } else {
                $this->db->prepare('UPDATE couriers SET ' . implode(', ', array_map(static fn(string $k): string => "{$k} = :{$k}", array_keys($row))) . ' WHERE id = :id')->execute($row + ['id' => $courier->id]);
            }
        } catch (\PDOException $error) {
            if ($error->getCode() === '23000') {
                throw new ValidationError('Este CPF já tem uma inscrição de entregador.');
            }
            throw $error;
        }
    }

    /** @param array $file no formato de $_FILES */
    public function addDocument(string $kind, array $file): void
    {
        $courier = $this->editable() ?? throw new ValidationError('Preencha os seus dados antes de enviar as fotos.');
        if (!isset(self::DOCUMENTS[$kind])) {
            throw new ValidationError('Tipo de foto desconhecido.');
        }
        $tmp = (string)($file['tmp_name'] ?? '');
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_file($tmp) || filesize($tmp) > self::MAX_BYTES) {
            throw new ValidationError('A foto não chegou ou é grande demais. Tente de novo.');
        }
        $info = @getimagesize($tmp);
        if ($info === false || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || $info[0] * $info[1] > 40_000_000) {
            throw new ValidationError('Envie a foto em JPG, PNG ou WebP.');
        }
        $image = @imagecreatefromstring((string)file_get_contents($tmp));
        if ($image === false) {
            throw new ValidationError('Não foi possível ler esta foto. Tire outra.');
        }
        // Gravar de novo tira os dados escondidos da foto, como a localização.
        imagepalettetotruecolor($image);
        if (max($info[0], $info[1]) > 1600) {
            $image = $info[0] >= $info[1] ? imagescale($image, 1600) : imagescale($image, (int)round($info[0] * 1600 / $info[1]), 1600);
        }
        $name = bin2hex(random_bytes(16)) . '.jpg';
        $dir = dirname(self::path($name));
        if ((!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) || !imagejpeg($image, self::path($name), 84)) {
            throw new \RuntimeException('Não foi possível gravar a foto do entregador.');
        }
        $old = $this->documents((int)$courier->id)[$kind] ?? null;
        $this->db->prepare('INSERT INTO courier_documents (courier_id, kind, file) VALUES (:c, :k, :f) ON DUPLICATE KEY UPDATE file = VALUES(file), created_at = NOW()')
            ->execute(['c' => $courier->id, 'k' => $kind, 'f' => $name]);
        if ($old !== null) {
            @unlink(self::path($old));
        }
    }

    public function submit(): void
    {
        $courier = $this->editable();
        $missing = $this->missing($courier);
        if ($missing !== []) {
            throw new ValidationError('Falta enviar: ' . mb_strtolower(implode(', ', $missing)) . '.');
        }
        $this->db->prepare("UPDATE couriers SET status = 'pending', applied_at = NOW(), review_note = NULL WHERE id = :c AND status IN ('draft','rejected')")->execute(['c' => $courier->id]);
    }

    /** O que falta para enviar. @return array<string,string> */
    public function missing(?object $courier): array
    {
        if ($courier === null || $courier->document === null) {
            return ['data' => 'Seus dados'] + self::DOCUMENTS;
        }
        $needed = $courier->vehicle === 'bicicleta' ? ['selfie' => self::DOCUMENTS['selfie']] : self::DOCUMENTS;
        return array_diff_key($needed, $this->documents((int)$courier->id));
    }

    /** @return array<string,string> tipo => arquivo */
    public function documents(int $courierId): array
    {
        $stmt = $this->db->prepare('SELECT kind, file FROM courier_documents WHERE courier_id = :c');
        $stmt->execute(['c' => $courierId]);
        return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    /** Arquivos da pessoa, para apagar junto com a conta. @return list<string> */
    public static function files(int $userId, PDO $db): array
    {
        $stmt = $db->prepare('SELECT d.file FROM courier_documents d JOIN couriers c ON c.id = d.courier_id WHERE c.user_id = :u');
        $stmt->execute(['u' => $userId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public static function path(string $file): string
    {
        return CONF_ROOT . '/storage/private/couriers/' . basename($file);
    }

    private function editable(): ?object
    {
        $courier = $this->courier();
        if ($courier !== null && !in_array($courier->status, self::EDITABLE, true)) {
            throw new ValidationError($courier->status === 'pending' ? 'Sua inscrição já está em análise.' : 'Para mudar estes dados, fale com a equipe Hunger.');
        }
        return $courier;
    }

    private static function date(mixed $value): ?\DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', (string)$value);
        return $date !== false && $date->format('Y-m-d') === $value ? $date : null;
    }

    public static function validCpf(string $cpf): bool
    {
        if (!preg_match('/^\d{11}$/', $cpf) || preg_match('/^(\d)\1{10}$/', $cpf)) {
            return false;
        }
        foreach ([9, 10] as $n) {
            $sum = 0;
            for ($i = 0; $i < $n; $i++) {
                $sum += (int)$cpf[$i] * ($n + 1 - $i);
            }
            if ((int)$cpf[$n] !== $sum * 10 % 11 % 10) {
                return false;
            }
        }
        return true;
    }
}
