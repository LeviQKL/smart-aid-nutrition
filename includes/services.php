<?php
declare(strict_types=1);

/**
 * Allocate stock to one food need using first-expiry-first-out.
 * Returns proposed lines plus coverage and shortage information.
 */
function propose_allocation(int $needId): array
{
    $stmt = db()->prepare('SELECT i.id, i.food_item_id, i.qty, i.unit, f.name
        FROM food_need_items i
        JOIN food_items f ON f.id = i.food_item_id
        WHERE i.food_need_id = ?
        ORDER BY f.name');
    $stmt->execute([$needId]);
    $items = $stmt->fetchAll();

    $lines = [];
    $shortages = [];
    $neededTotal = 0.0;
    $allocatedTotal = 0.0;

    // one query for all items; remote DB round trips are expensive
    $stockByItem = [];
    if ($items !== []) {
        $itemIds = array_values(array_unique(array_map(static fn(array $item): int => (int) $item['food_item_id'], $items)));
        $placeholders = implode(',', array_fill(0, count($itemIds), '?'));
        $stockStmt = db()->prepare("SELECT id, food_item_id, qty, expiry_date FROM food_stock
            WHERE food_item_id IN ($placeholders) AND status = 'available' AND qty > 0
              AND (expiry_date IS NULL OR expiry_date >= CURDATE())
            ORDER BY expiry_date IS NULL, expiry_date ASC, id ASC");
        $stockStmt->execute($itemIds);
        foreach ($stockStmt->fetchAll() as $batch) {
            $stockByItem[(int) $batch['food_item_id']][] = $batch;
        }
    }

    foreach ($items as $item) {
        $remaining = (float) $item['qty'];
        $neededTotal += $remaining;

        foreach ($stockByItem[(int) $item['food_item_id']] ?? [] as $batch) {
            if ($remaining <= 0) {
                break;
            }
            $take = min($remaining, (float) $batch['qty']);
            if ($take <= 0) {
                continue;
            }
            $lines[] = [
                'stock_id'    => (int) $batch['id'],
                'food_item_id'=> (int) $item['food_item_id'],
                'name'        => $item['name'],
                'unit'        => $item['unit'],
                'qty'         => $take,
                'needed'      => (float) $item['qty'],
                'expiry_date' => $batch['expiry_date'],
            ];
            $remaining -= $take;
            $allocatedTotal += $take;
        }

        if ($remaining > 0) {
            $shortages[] = [
                'food_item_id' => (int) $item['food_item_id'],
                'name'         => $item['name'],
                'unit'         => $item['unit'],
                'shortage'     => $remaining,
            ];
            $allocatedTotal += 0;
        }
    }

    $coverage = $neededTotal > 0 ? round($allocatedTotal / $neededTotal * 100, 1) : 0.0;

    return [
        'items'       => $items,
        'lines'       => $lines,
        'shortages'   => $shortages,
        'coverage'    => $coverage,
        'complete'    => $shortages === [] && $lines !== [],
    ];
}

/**
 * Approve the FEFO allocation, deduct stock, and create the distribution schedule.
 */
function approve_allocation(int $needId, int $userId, string $scheduledDate, string $address, string $note = ''): int
{
    $pdo = db();
    $pdo->beginTransaction();

    try {
        $stmt = $pdo->prepare("SELECT n.*, b.address AS request_address, r.status AS request_status
            FROM food_needs n
            JOIN aid_requests r ON r.id = n.aid_request_id
            JOIN beneficiaries b ON b.id = r.beneficiary_id
            WHERE n.id = ? FOR UPDATE");
        $stmt->execute([$needId]);
        $need = $stmt->fetch();

        if (!$need) {
            throw new RuntimeException('Data kebutuhan pangan tidak ditemukan.');
        }
        if (!in_array($need['status'], ['sent', 'partially_matched'], true)) {
            throw new RuntimeException('Kebutuhan ini sudah diproses atau belum dikirim.');
        }

        $allocation = propose_allocation($needId);
        if (!$allocation['complete']) {
            throw new RuntimeException('Stok belum mencukupi seluruh kebutuhan. Lengkapi stok terlebih dahulu.');
        }
        if ($scheduledDate === '') {
            throw new RuntimeException('Tanggal penyaluran wajib diisi.');
        }

        foreach ($allocation['lines'] as $line) {
            $stockStmt = $pdo->prepare("SELECT qty FROM food_stock WHERE id = ? FOR UPDATE");
            $stockStmt->execute([$line['stock_id']]);
            $available = (float) $stockStmt->fetchColumn();

            if ($available + 0.0001 < $line['qty']) {
                throw new RuntimeException('Stok berubah saat proses berjalan. Muat ulang halaman dan coba lagi.');
            }

            $deduct = $pdo->prepare("UPDATE food_stock
                SET qty = qty - ?, status = CASE WHEN qty - ? <= 0 THEN 'depleted' ELSE 'available' END
                WHERE id = ?");
            $deduct->execute([$line['qty'], $line['qty'], $line['stock_id']]);

            $pdo->prepare("INSERT INTO smart_matches (food_need_id, food_stock_id, food_item_id, qty, unit, status, approved_by, approved_at, created_at)
                VALUES (?, ?, ?, ?, ?, 'approved', ?, NOW(), NOW())")
                ->execute([$needId, $line['stock_id'], $line['food_item_id'], $line['qty'], $line['unit'], $userId]);
        }

        $institutionStmt = $pdo->prepare('SELECT institution_id FROM users WHERE id = ?');
        $institutionStmt->execute([$userId]);
        $foodbankId = $institutionStmt->fetchColumn() ?: null;

        $pdo->prepare("INSERT INTO distributions (aid_request_id, food_need_id, foodbank_id, scheduled_date, address, status, note, created_by, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, 'scheduled', ?, ?, NOW(), NOW())")
            ->execute([
                $need['aid_request_id'],
                $needId,
                $foodbankId,
                $scheduledDate,
                $address !== '' ? $address : (string) $need['request_address'],
                $note,
                $userId,
            ]);
        $distributionId = (int) $pdo->lastInsertId();

        foreach ($allocation['lines'] as $line) {
            $pdo->prepare('INSERT INTO distribution_items (distribution_id, food_item_id, stock_id, qty, unit) VALUES (?, ?, ?, ?, ?)')
                ->execute([$distributionId, $line['food_item_id'], $line['stock_id'], $line['qty'], $line['unit']]);
        }

        $pdo->prepare("UPDATE food_needs SET status = 'matched', updated_at = NOW() WHERE id = ?")->execute([$needId]);
        $pdo->prepare("UPDATE aid_requests SET status = 'scheduled', updated_at = NOW() WHERE id = ?")->execute([$need['aid_request_id']]);

        $pdo->commit();
        log_activity('match.approve', 'food_need', $needId, 'Smart matching disetujui dan jadwal dibuat');
        return $distributionId;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/**
 * Move a distribution through its lifecycle and keep the request in sync.
 */
function advance_distribution(int $distributionId, string $status, int $userId, ?string $proofPath = null, string $note = ''): void
{
    $allowed = ['scheduled' => ['on_delivery', 'cancelled'], 'on_delivery' => ['delivered', 'cancelled'], 'delivered' => ['received']];
    $pdo = db();
    $pdo->beginTransaction();

    try {
        $stmt = $pdo->prepare('SELECT * FROM distributions WHERE id = ? FOR UPDATE');
        $stmt->execute([$distributionId]);
        $distribution = $stmt->fetch();
        if (!$distribution) {
            throw new RuntimeException('Jadwal penyaluran tidak ditemukan.');
        }
        if (!in_array($status, $allowed[$distribution['status']] ?? [], true)) {
            throw new RuntimeException('Status tidak dapat diubah dari ' . status_label($distribution['status']) . ' ke ' . status_label($status) . '.');
        }
        if ($status === 'delivered' && !$proofPath) {
            throw new RuntimeException('Unggah foto bukti penyaluran sebelum menandai terkirim.');
        }

        $proof = $proofPath ?: $distribution['proof_file'];
        $pdo->prepare('UPDATE distributions SET status = ?, proof_file = ?, note = ?, updated_at = NOW(),
                delivered_at = IF(? = "delivered", NOW(), delivered_at),
                received_at = IF(? = "received", NOW(), received_at)
            WHERE id = ?')
            ->execute([$status, $proof, $note !== '' ? $note : $distribution['note'], $status, $status, $distributionId]);

        if ($status === 'received') {
            $pdo->prepare("UPDATE aid_requests SET status = 'received', updated_at = NOW() WHERE id = ?")->execute([$distribution['aid_request_id']]);
            $pdo->prepare("UPDATE food_needs SET status = 'distributed', updated_at = NOW() WHERE id = ?")->execute([$distribution['food_need_id']]);
        }
        if ($status === 'cancelled') {
            $matches = $pdo->prepare("SELECT id, food_stock_id, qty FROM smart_matches
                WHERE food_need_id = ? AND status = 'approved' FOR UPDATE");
            $matches->execute([$distribution['food_need_id']]);
            foreach ($matches->fetchAll() as $match) {
                $pdo->prepare("UPDATE food_stock
                    SET qty = qty + ?,
                        status = CASE WHEN expiry_date IS NOT NULL AND expiry_date < CURDATE() THEN 'expired' ELSE 'available' END
                    WHERE id = ?")
                    ->execute([$match['qty'], $match['food_stock_id']]);
            }
            $pdo->prepare("UPDATE smart_matches SET status = 'cancelled' WHERE food_need_id = ? AND status = 'approved'")
                ->execute([$distribution['food_need_id']]);
            $pdo->prepare("UPDATE food_needs SET status = 'sent', updated_at = NOW() WHERE id = ?")->execute([$distribution['food_need_id']]);
            $pdo->prepare("UPDATE aid_requests SET status = 'verified', updated_at = NOW() WHERE id = ?")->execute([$distribution['aid_request_id']]);
        }

        $pdo->commit();
        log_activity('distribution.' . $status, 'distribution', $distributionId, 'Status penyaluran diperbarui');
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function verify_food_donation(int $donationId, int $userId): void
{
    $pdo = db();
    $pdo->beginTransaction();

    try {
        $stmt = $pdo->prepare("SELECT * FROM donations WHERE id = ? AND type = 'food' FOR UPDATE");
        $stmt->execute([$donationId]);
        $donation = $stmt->fetch();
        if (!$donation || $donation['status'] !== 'pending') {
            throw new RuntimeException('Donasi tidak ditemukan atau sudah diproses.');
        }

        $items = $pdo->prepare('SELECT i.*, f.name AS food_name
            FROM food_donation_items i
            JOIN food_items f ON f.id = i.food_item_id
            WHERE i.donation_id = ?');
        $items->execute([$donationId]);
        $goodItems = 0;

        foreach ($items->fetchAll() as $item) {
            if ($item['condition'] !== 'good') {
                continue;
            }
            if ($item['expiry_date'] && $item['expiry_date'] < date('Y-m-d')) {
                throw new RuntimeException('Item ' . $item['food_name'] . ' sudah kedaluwarsa dan tidak bisa masuk stok.');
            }
            $pdo->prepare("INSERT INTO food_stock (food_item_id, qty, unit, expiry_date, source, donation_id, status, created_at)
                VALUES (?, ?, ?, ?, 'donation', ?, 'available', NOW())")
                ->execute([$item['food_item_id'], $item['qty'], $item['unit'], $item['expiry_date'], $donationId]);
            $goodItems++;
        }

        if ($goodItems === 0) {
            throw new RuntimeException('Donasi ini tidak memiliki item layak. Tolak donasi dengan catatan.');
        }

        $pdo->prepare("UPDATE donations SET status = 'verified', verified_by = ?, verified_at = NOW(), updated_at = NOW() WHERE id = ?")
            ->execute([$userId, $donationId]);
        $pdo->commit();
        log_activity('donation.verify', 'donation', $donationId, 'Donasi makanan diverifikasi');
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function verify_fund_donation(int $donationId, int $userId, string $action, string $note = ''): void
{
    if (!in_array($action, ['verify', 'reject'], true)) {
        throw new RuntimeException('Aksi verifikasi tidak dikenali.');
    }
    $status = $action === 'verify' ? 'verified' : 'rejected';
    $rejection = $action === 'reject'
        ? ($note !== '' ? $note : 'Bukti transfer belum dapat diverifikasi.')
        : null;
    $stmt = db()->prepare("UPDATE donations SET status = ?, rejection_note = ?, verified_by = ?, verified_at = NOW(), updated_at = NOW()
        WHERE id = ? AND type = 'fund' AND status = 'pending'");
    $stmt->execute([$status, $rejection, $userId, $donationId]);
    if ($stmt->rowCount() === 0) {
        throw new RuntimeException('Donasi tidak ditemukan atau sudah diproses.');
    }
    log_activity('donation.' . $action, 'donation', $donationId, 'Verifikasi donasi dana');
}

function record_fund_usage(int $donationId, int $userId, string $description, float $amount, ?string $receiptPath, array $purchases): void
{
    $pdo = db();
    $pdo->beginTransaction();

    try {
        $stmt = $pdo->prepare("SELECT * FROM donations d JOIN fund_donations f ON f.donation_id = d.id
            WHERE d.id = ? AND d.type = 'fund' AND d.status = 'verified' FOR UPDATE");
        $stmt->execute([$donationId]);
        $donation = $stmt->fetch();
        if (!$donation) {
            throw new RuntimeException('Donasi dana belum terverifikasi.');
        }
        if ($amount <= 0) {
            throw new RuntimeException('Nominal penggunaan dana harus lebih dari nol.');
        }

        $usedStmt = $pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM fund_usages WHERE donation_id = ?');
        $usedStmt->execute([$donationId]);
        $used = (float) $usedStmt->fetchColumn();
        if ($used + $amount > (float) $donation['amount'] + 0.0001) {
            throw new RuntimeException('Nominal penggunaan melebihi saldo donasi dana yang tersisa (' . rupiah((float) $donation['amount'] - $used) . ').');
        }

        $pdo->prepare('INSERT INTO fund_usages (donation_id, description, amount, receipt_file, created_by, created_at)
            VALUES (?, ?, ?, ?, ?, NOW())')
            ->execute([$donationId, $description, $amount, $receiptPath, $userId]);
        $usageId = (int) $pdo->lastInsertId();

        foreach ($purchases as $purchase) {
            if (empty($purchase['food_item_id']) || (float) $purchase['qty'] <= 0) {
                continue;
            }
            $pdo->prepare("INSERT INTO food_stock (food_item_id, qty, unit, expiry_date, source, fund_usage_id, status, created_at)
                VALUES (?, ?, ?, ?, 'fund_procurement', ?, 'available', NOW())")
                ->execute([
                    (int) $purchase['food_item_id'],
                    (float) $purchase['qty'],
                    $purchase['unit'] ?: 'pcs',
                    $purchase['expiry_date'] ?: null,
                    $usageId,
                ]);
        }

        $pdo->commit();
        log_activity('fund.usage', 'donation', $donationId, 'Penggunaan dana donasi dicatat');
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function landing_stats(): array
{
    $row = db()->query("SELECT
        (SELECT COUNT(*) FROM beneficiaries WHERE verified_at IS NOT NULL) AS beneficiaries,
        (SELECT COUNT(*) FROM aid_requests WHERE status = 'received') AS distributed,
        (SELECT COUNT(*) FROM donations WHERE status = 'verified') AS donations,
        (SELECT COUNT(*) FROM institutions WHERE status = 'active') AS institutions")->fetch();

    return [
        'beneficiaries' => (int) ($row['beneficiaries'] ?? 0),
        'distributed'   => (int) ($row['distributed'] ?? 0),
        'donations'     => (int) ($row['donations'] ?? 0),
        'institutions'  => (int) ($row['institutions'] ?? 0),
    ];
}

function open_food_needs(int $limit = 6): array
{
    $stmt = db()->prepare("SELECT n.id, n.priority, n.created_at, b.kelurahan, b.kecamatan,
            r.family_size,
            COUNT(DISTINCT i.food_item_id) AS item_count,
            COALESCE(SUM(i.qty), 0) AS total_qty
        FROM food_needs n
        JOIN aid_requests r ON r.id = n.aid_request_id
        JOIN beneficiaries b ON b.id = r.beneficiary_id
        LEFT JOIN food_need_items i ON i.food_need_id = n.id
        WHERE n.status IN ('sent', 'partially_matched') AND r.status IN ('verified', 'scheduled')
        GROUP BY n.id, n.priority, n.created_at, b.kelurahan, b.kecamatan, r.family_size
        ORDER BY FIELD(n.priority, 'urgent', 'high', 'medium', 'low'), n.created_at ASC
        LIMIT " . max(1, $limit));
    $stmt->execute();
    return $stmt->fetchAll();
}

function need_items(int $needId): array
{
    static $cache = [];
    if (!array_key_exists($needId, $cache)) {
        $stmt = db()->prepare('SELECT i.*, f.name FROM food_need_items i JOIN food_items f ON f.id = i.food_item_id WHERE i.food_need_id = ? ORDER BY f.name');
        $stmt->execute([$needId]);
        $cache[$needId] = $stmt->fetchAll();
    }
    return $cache[$needId];
}

function food_items(bool $activeOnly = true): array
{
    $sql = 'SELECT * FROM food_items' . ($activeOnly ? ' WHERE is_active = 1' : '') . ' ORDER BY name';
    return db()->query($sql)->fetchAll();
}

function distribution_items(int $distributionId): array
{
    $stmt = db()->prepare('SELECT d.*, f.name FROM distribution_items d JOIN food_items f ON f.id = d.food_item_id WHERE d.distribution_id = ? ORDER BY f.name');
    $stmt->execute([$distributionId]);
    return $stmt->fetchAll();
}

function donation_items(int $donationId): array
{
    $stmt = db()->prepare('SELECT d.*, f.name FROM food_donation_items d JOIN food_items f ON f.id = d.food_item_id WHERE d.donation_id = ?');
    $stmt->execute([$donationId]);
    return $stmt->fetchAll();
}

function donor_impact(int $donorId): array
{
    $stmt = db()->prepare("SELECT
        (SELECT COUNT(*) FROM donations WHERE donor_id = ? AND status = 'verified') AS verified_count,
        (SELECT COUNT(*) FROM food_donation_items i JOIN donations d ON d.id = i.donation_id WHERE d.donor_id = ? AND d.status = 'verified') AS food_items,
        (SELECT COALESCE(SUM(f.amount), 0) FROM fund_donations f JOIN donations d ON d.id = f.donation_id WHERE d.donor_id = ? AND d.status = 'verified') AS fund_total,
        (SELECT COUNT(DISTINCT di.distribution_id) FROM distribution_items di
            JOIN food_stock s ON s.id = di.stock_id
            LEFT JOIN donations food_don ON food_don.id = s.donation_id
            LEFT JOIN fund_usages fu ON fu.id = s.fund_usage_id
            LEFT JOIN donations fund_don ON fund_don.id = fu.donation_id
            WHERE di.stock_id IS NOT NULL AND (food_don.donor_id = ? OR fund_don.donor_id = ?)) AS distributed_count");
    $stmt->execute([$donorId, $donorId, $donorId, $donorId, $donorId]);
    return $stmt->fetch() ?: [];
}

function reject_donation(int $donationId, int $userId, string $note): void
{
    $stmt = db()->prepare("UPDATE donations SET status = 'rejected', rejection_note = ?, verified_by = ?, verified_at = NOW(), updated_at = NOW()
        WHERE id = ? AND status = 'pending'");
    $stmt->execute([$note !== '' ? $note : 'Donasi belum memenuhi standar kelayakan.', $userId, $donationId]);
    if ($stmt->rowCount() === 0) {
        throw new RuntimeException('Donasi tidak ditemukan atau sudah diproses.');
    }
    log_activity('donation.reject', 'donation', $donationId, 'Donasi ditolak oleh food bank');
}

/** Mark available batches past their expiry date so they never enter a match. */
function expire_stale_stock(): void
{
    db()->exec("UPDATE food_stock SET status = 'expired'
        WHERE status = 'available' AND expiry_date IS NOT NULL AND expiry_date < CURDATE()");
}

function food_stock_availability(bool $refresh = false): array
{
    static $map = null;
    if ($map !== null && !$refresh) {
        return $map;
    }
    $rows = db()->query("SELECT food_item_id, COALESCE(SUM(qty), 0) AS qty
        FROM food_stock
        WHERE status = 'available' AND qty > 0 AND (expiry_date IS NULL OR expiry_date >= CURDATE())
        GROUP BY food_item_id")->fetchAll();
    $map = [];
    foreach ($rows as $row) {
        $map[(int) $row['food_item_id']] = (float) $row['qty'];
    }
    return $map;
}

/** Rough stock coverage of a need, weighted by quantity across its items. */
function need_stock_coverage(int $needId, ?array $items = null, ?array $available = null): float
{
    $items = $items ?? need_items($needId);
    $available = $available ?? food_stock_availability();
    $needed = 0.0;
    $covered = 0.0;
    foreach ($items as $item) {
        $qty = (float) $item['qty'];
        $needed += $qty;
        $covered += min($qty, $available[(int) $item['food_item_id']] ?? 0.0);
    }
    return $needed > 0 ? round($covered / $needed * 100, 0) : 0.0;
}

function beneficiary_for_user(int $userId): ?array
{
    $stmt = db()->prepare('SELECT * FROM beneficiaries WHERE user_id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function active_puskesmas(): array
{
    return db()->query("SELECT * FROM institutions WHERE type = 'puskesmas' AND status = 'active' ORDER BY name")->fetchAll();
}

function active_foodbank(): ?array
{
    $row = db()->query("SELECT * FROM institutions WHERE type = 'foodbank' AND status = 'active' ORDER BY id LIMIT 1")->fetch();
    return $row ?: null;
}

function qty_label(float|int|string|null $qty, string $unit = ''): string
{
    $number = number_id((float) $qty, fmod((float) $qty, 1.0) === 0.0 ? 0 : 1);
    return trim($number . ' ' . $unit);
}

function pending_food_donations(int $limit = 0): array
{
    $sql = "SELECT d.*, u.name AS donor_name,
            (SELECT COUNT(*) FROM food_donation_items i WHERE i.donation_id = d.id) AS item_count,
            (SELECT COALESCE(SUM(i.qty), 0) FROM food_donation_items i WHERE i.donation_id = d.id) AS total_qty
        FROM donations d JOIN users u ON u.id = d.donor_id
        WHERE d.type = 'food' AND d.status = 'pending'
        ORDER BY d.created_at ASC";
    if ($limit > 0) {
        $sql .= ' LIMIT ' . max(1, $limit);
    }
    return db()->query($sql)->fetchAll();
}

function pending_fund_donations(int $limit = 0): array
{
    $sql = "SELECT d.*, u.name AS donor_name, f.amount, f.bank_name, f.sender_name, f.transfer_proof
        FROM donations d
        JOIN users u ON u.id = d.donor_id
        JOIN fund_donations f ON f.donation_id = d.id
        WHERE d.type = 'fund' AND d.status = 'pending'
        ORDER BY d.created_at ASC";
    if ($limit > 0) {
        $sql .= ' LIMIT ' . max(1, $limit);
    }
    return db()->query($sql)->fetchAll();
}

function distributions_for_need(int $needId): array
{
    $stmt = db()->prepare('SELECT * FROM distributions WHERE food_need_id = ? ORDER BY created_at DESC');
    $stmt->execute([$needId]);
    return $stmt->fetchAll();
}

/** Distributions that can be traced back to a donor's food or fund donation. */
function donor_distributions(int $donorId, int $limit = 0): array
{
    $sql = "SELECT DISTINCT d.*, b.kelurahan, b.kecamatan, n.priority,
            (SELECT COUNT(*) FROM distribution_items i WHERE i.distribution_id = d.id) AS item_count
        FROM distributions d
        JOIN distribution_items di ON di.distribution_id = d.id
        JOIN food_stock s ON s.id = di.stock_id
        LEFT JOIN donations food_don ON food_don.id = s.donation_id
        LEFT JOIN fund_usages fu ON fu.id = s.fund_usage_id
        LEFT JOIN donations fund_don ON fund_don.id = fu.donation_id
        JOIN food_needs n ON n.id = d.food_need_id
        JOIN aid_requests r ON r.id = d.aid_request_id
        JOIN beneficiaries b ON b.id = r.beneficiary_id
        WHERE (food_don.donor_id = ? OR fund_don.donor_id = ?)
          AND d.proof_file IS NOT NULL
        ORDER BY d.scheduled_date DESC, d.id DESC";
    if ($limit > 0) {
        $sql .= ' LIMIT ' . max(1, $limit);
    }
    $stmt = db()->prepare($sql);
    $stmt->execute([$donorId, $donorId]);
    return $stmt->fetchAll();
}
