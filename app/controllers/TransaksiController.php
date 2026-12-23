<?php

require_once __DIR__ . '/../core/ApiHelpers.php';

class TransaksiController
{
    public function __construct(private PDO $pdo)
    {
    }

    public function index(): void
    {
        api_require_permission($this->pdo, 'transaksi', 'lihat');
        $statement = $this->pdo->query(
            'SELECT t.id AS id_transaksi, t.no_transaksi, t.tanggal AS tanggal_transaksi, t.waktu,
                    t.id_pelanggan, t.id_pelayanan, t.subtotal, t.biaya_layanan, t.pajak, t.total_bayar,
                    t.uang_diterima, t.kembali, t.status_pembayaran, t.nomor_bukti,
                    c.nama AS nama_pelanggan, m.keterangan AS metode_pembayaran
             FROM transaksi t
             JOIN pelanggan c ON c.id = t.id_pelanggan
             JOIN metode m ON m.id = t.id_metode_pembayaran
             ORDER BY t.tanggal DESC, t.waktu DESC, t.id DESC'
        );
        $transactions = $statement->fetchAll();
        if ($transactions) {
            $ids = array_map(static fn(array $transaction): int => (int)$transaction['id_transaksi'], $transactions);
            $placeholders = implode(', ', array_fill(0, count($ids), '?'));
            $details = $this->pdo->prepare(
                "SELECT d.id_transaksi, d.qty, d.sub_total,
                        CONCAT(p.merek_ban, ' ', p.tipe_ban, ' ', p.ukuran_ban) AS nama_produk
                 FROM detail d
                 JOIN produk p ON p.id = d.id_produk
                 WHERE d.id_transaksi IN ($placeholders)
                 ORDER BY d.id"
            );
            $details->execute($ids);
            $itemsByTransaction = [];
            foreach ($details->fetchAll() as $item) {
                $itemsByTransaction[(int)$item['id_transaksi']][] = [
                    'nama_produk' => $item['nama_produk'],
                    'qty' => (int)$item['qty'],
                    'sub_total' => (float)$item['sub_total'],
                ];
            }
            foreach ($transactions as &$transaction) {
                $transaction['items'] = $itemsByTransaction[(int)$transaction['id_transaksi']] ?? [];
            }
            unset($transaction);
        }
        api_response(['success' => true, 'data' => $transactions]);
    }

    public function store(): void
    {
        $userId = api_require_permission($this->pdo, 'transaksi', 'tambah');
        $data = api_request_data();
        $customerId = api_positive_int($data['id_pelanggan'] ?? null, 'id_pelanggan');
        $serviceId = null;
        if (isset($data['id_pelayanan']) && $data['id_pelayanan'] !== '') {
            $serviceId = api_positive_int($data['id_pelayanan'], 'id_pelayanan');
        }
        if (isset($data['items']) && !is_array($data['items'])) {
            api_response(['success' => false, 'message' => 'Daftar item transaksi tidak valid.'], 400);
        }
        $items = $data['items'] ?? [];

        $this->pdo->beginTransaction();
        try {
            $serviceData = null;
            if ($serviceId !== null) {
                $service = $this->pdo->prepare(
                    'SELECT id, id_pelanggan, id_produk, qty, status
                     FROM pelayanan WHERE id = :id FOR UPDATE'
                );
                $service->execute(['id' => $serviceId]);
                $serviceData = $service->fetch();
                if (!$serviceData) {
                    $this->pdo->rollBack();
                    api_response(['success' => false, 'message' => 'Data pelayanan tidak ditemukan.'], 404);
                }
                if ((int)$serviceData['id_pelanggan'] !== $customerId) {
                    $this->pdo->rollBack();
                    api_response(['success' => false, 'message' => 'Pelayanan bukan milik pelanggan yang dipilih.'], 400);
                }
                if ($serviceData['status'] !== 'Selesai') {
                    $this->pdo->rollBack();
                    api_response(['success' => false, 'message' => 'Transaksi hanya dapat dikaitkan dengan pelayanan yang selesai.'], 409);
                }
                $existing = $this->pdo->prepare(
                    "SELECT id FROM transaksi
                     WHERE id_pelayanan = :service_id AND status_pembayaran <> 'Dibatalkan'
                     LIMIT 1"
                );
                $existing->execute(['service_id' => $serviceId]);
                if ($existing->fetchColumn() !== false) {
                    $this->pdo->rollBack();
                    api_response(['success' => false, 'message' => 'Pelayanan ini sudah memiliki transaksi.'], 409);
                }
            }

            if (!$items && $serviceData !== null) {
                $items = [[
                    'id_produk' => $serviceData['id_produk'],
                    'qty' => $serviceData['qty'],
                ]];
            }
            if (!$items) {
                $this->pdo->rollBack();
                api_response(['success' => false, 'message' => 'Tambahkan minimal satu produk ke transaksi.'], 400);
            }

            $quantities = [];
            foreach ($items as $item) {
                if (!is_array($item)) {
                    $this->pdo->rollBack();
                    api_response(['success' => false, 'message' => 'Format item transaksi tidak valid.'], 400);
                }
                $productId = api_positive_int($item['id_produk'] ?? null, 'id_produk');
                $quantity = api_positive_int($item['qty'] ?? null, 'qty');
                $quantities[$productId] = ($quantities[$productId] ?? 0) + $quantity;
            }
            ksort($quantities, SORT_NUMERIC);

            $productQuery = $this->pdo->prepare('SELECT harga_ban, stok FROM produk WHERE id = :id FOR UPDATE');
            $lines = [];
            $subtotal = 0.0;
            foreach ($quantities as $productId => $quantity) {
                $productQuery->execute(['id' => $productId]);
                $product = $productQuery->fetch();
                if (!$product) {
                    $this->pdo->rollBack();
                    api_response(['success' => false, 'message' => 'Produk #' . $productId . ' tidak ditemukan.'], 404);
                }
                if ($quantity > (int)$product['stok']) {
                    $this->pdo->rollBack();
                    api_response(['success' => false, 'message' => 'Stok produk #' . $productId . ' tidak mencukupi.'], 409);
                }
                $price = (float)$product['harga_ban'];
                $lineSubtotal = round($price * $quantity, 2);
                $subtotal += $lineSubtotal;
                $lines[] = [
                    'product_id' => (int)$productId,
                    'price' => $price,
                    'quantity' => $quantity,
                    'subtotal' => $lineSubtotal,
                ];
            }

            $parameters = $this->pdo->query(
                "SELECT MAX(CASE WHEN LOWER(nama_biaya) = 'biaya layanan' THEN persen END) AS service_rate,
                        MAX(CASE WHEN LOWER(nama_biaya) IN ('ppn', 'pajak') THEN persen END) AS tax_rate
                 FROM parameter"
            )->fetch();
            if ($parameters['service_rate'] === null || $parameters['tax_rate'] === null) {
                $this->pdo->rollBack();
                api_response(['success' => false, 'message' => 'Parameter biaya layanan atau PPN belum dikonfigurasi.'], 409);
            }
            $method = $this->pdo->query(
                "SELECT id FROM metode WHERE LOWER(keterangan) = 'tunai' LIMIT 1"
            )->fetchColumn();
            if ($method === false) {
                $this->pdo->rollBack();
                api_response(['success' => false, 'message' => 'Metode pembayaran Tunai belum tersedia.'], 409);
            }

            $subtotal = round($subtotal, 2);
            $serviceFee = round($subtotal * (float)$parameters['service_rate'] / 100, 2);
            $tax = round(($subtotal + $serviceFee) * (float)$parameters['tax_rate'] / 100, 2);
            $total = $subtotal + $serviceFee + $tax;
            $transactionNumber = 'TRX-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));

            $insert = $this->pdo->prepare(
                "INSERT INTO transaksi
                 (no_transaksi, tanggal, waktu, id_user, id_pelanggan, id_pelayanan,
                  subtotal, biaya_layanan, pajak, total_bayar, id_metode_pembayaran,
                  uang_diterima, kembali, status_pembayaran)
                 VALUES
                 (:number, CURDATE(), CURTIME(), :user_id, :customer_id, :service_id,
                  :subtotal, :service_fee, :tax, :total, :method_id, 0, 0, 'Belum Lunas')"
            );
            $insert->execute([
                'number' => $transactionNumber,
                'user_id' => $userId,
                'customer_id' => $customerId,
                'service_id' => $serviceId,
                'subtotal' => $subtotal,
                'service_fee' => $serviceFee,
                'tax' => $tax,
                'total' => $total,
                'method_id' => (int)$method,
            ]);
            $transactionId = (int)$this->pdo->lastInsertId();

            $detail = $this->pdo->prepare(
                'INSERT INTO detail (id_transaksi, id_produk, harga_jual, qty, sub_total)
                 VALUES (:transaction_id, :product_id, :price, :qty, :subtotal)'
            );
            foreach ($lines as $line) {
                $detail->execute([
                    'transaction_id' => $transactionId,
                    'product_id' => $line['product_id'],
                    'price' => $line['price'],
                    'qty' => $line['quantity'],
                    'subtotal' => $line['subtotal'],
                ]);
            }
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }

        api_response([
            'success' => true,
            'message' => 'Transaksi berhasil dibuat.',
            'data' => [
                'id_transaksi' => $transactionId,
                'no_transaksi' => $transactionNumber,
                'subtotal' => $subtotal,
                'biaya_layanan' => $serviceFee,
                'pajak' => $tax,
                'total_bayar' => $total,
                'status_pembayaran' => 'Belum Lunas',
            ],
        ], 201);
    }

    public function updatePayment(): void
    {
        api_require_permission($this->pdo, 'transaksi', 'ubah');
        $data = api_request_data();
        $transactionId = api_positive_int($data['id_transaksi'] ?? null, 'id_transaksi');
        if (($data['status_pembayaran'] ?? '') !== 'Lunas') {
            api_response(['success' => false, 'message' => 'Status pembayaran harus Lunas.'], 400);
        }
        $paymentMethod = trim((string)($data['metode_pembayaran'] ?? ''));
        if ($paymentMethod === '') {
            api_response(['success' => false, 'message' => 'Metode pembayaran wajib dipilih.'], 400);
        }
        $receivedInput = $data['uang_diterima'] ?? null;
        if ($receivedInput !== null && (!is_numeric($receivedInput) || (float)$receivedInput < 0)) {
            api_response(['success' => false, 'message' => 'Jumlah uang diterima tidak valid.'], 400);
        }

        $this->pdo->beginTransaction();
        try {
            $transactionQuery = $this->pdo->prepare(
                'SELECT total_bayar, no_transaksi, status_pembayaran
                 FROM transaksi WHERE id = :id FOR UPDATE'
            );
            $transactionQuery->execute(['id' => $transactionId]);
            $transaction = $transactionQuery->fetch();
            if (!$transaction) {
                $this->pdo->rollBack();
                api_response(['success' => false, 'message' => 'Transaksi tidak ditemukan.'], 404);
            }
            if ($transaction['status_pembayaran'] !== 'Belum Lunas') {
                $this->pdo->rollBack();
                api_response(['success' => false, 'message' => 'Transaksi ini sudah dibayar.'], 409);
            }

            $method = $this->pdo->prepare(
                'SELECT id FROM metode WHERE LOWER(keterangan) = LOWER(:method) LIMIT 1'
            );
            $method->execute(['method' => $paymentMethod]);
            $methodId = $method->fetchColumn();
            if ($methodId === false) {
                $this->pdo->rollBack();
                api_response(['success' => false, 'message' => 'Metode pembayaran tidak ditemukan.'], 400);
            }

            $total = (float)$transaction['total_bayar'];
            $received = $receivedInput === null ? $total : round((float)$receivedInput, 2);
            if ($received < $total) {
                $this->pdo->rollBack();
                api_response(['success' => false, 'message' => 'Uang diterima belum mencukupi total tagihan.'], 400);
            }

            $details = $this->pdo->prepare(
                'SELECT d.id_produk, d.qty, p.stok
                 FROM detail d JOIN produk p ON p.id = d.id_produk
                 WHERE d.id_transaksi = :transaction_id
                 ORDER BY d.id_produk
                 FOR UPDATE'
            );
            $details->execute(['transaction_id' => $transactionId]);
            $lines = $details->fetchAll();
            if (!$lines) {
                $this->pdo->rollBack();
                api_response(['success' => false, 'message' => 'Transaksi tidak memiliki detail produk.'], 409);
            }
            foreach ($lines as $line) {
                if ((int)$line['qty'] > (int)$line['stok']) {
                    $this->pdo->rollBack();
                    api_response(['success' => false, 'message' => 'Stok produk tidak mencukupi untuk menyelesaikan pembayaran.'], 409);
                }
            }

            $decreaseStock = $this->pdo->prepare('UPDATE produk SET stok = stok - :qty WHERE id = :id');
            $addStockRecord = $this->pdo->prepare(
                "INSERT INTO stok (id_produk, tanggal, jenis, qty, sumber, keterangan)
                 VALUES (:product_id, CURDATE(), 'Keluar', :qty, 'Transaksi', :description)"
            );
            foreach ($lines as $line) {
                $decreaseStock->execute([
                    'qty' => (int)$line['qty'],
                    'id' => (int)$line['id_produk'],
                ]);
                $addStockRecord->execute([
                    'product_id' => (int)$line['id_produk'],
                    'qty' => (int)$line['qty'],
                    'description' => $transaction['no_transaksi'],
                ]);
            }

            $receiptNumber = 'BKT-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
            $update = $this->pdo->prepare(
                "UPDATE transaksi
                 SET id_metode_pembayaran = :method_id,
                     uang_diterima = :received,
                     kembali = :change_amount,
                     status_pembayaran = 'Lunas',
                     nomor_bukti = :receipt,
                     tanggal_cetak = CURDATE()
                 WHERE id = :id"
            );
            $update->execute([
                'method_id' => (int)$methodId,
                'received' => $received,
                'change_amount' => round($received - $total, 2),
                'receipt' => $receiptNumber,
                'id' => $transactionId,
            ]);
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }

        api_response([
            'success' => true,
            'message' => 'Pembayaran berhasil dikonfirmasi.',
            'data' => ['nomor_bukti' => $receiptNumber],
        ]);
    }

    public function cancel(): void
    {
        $userId = api_require_permission($this->pdo, 'transaksi', 'hapus');
        $transactionId = api_positive_int($_GET['id'] ?? null, 'id');

        $this->pdo->beginTransaction();
        try {
            $query = $this->pdo->prepare(
                'SELECT status_pembayaran FROM transaksi WHERE id = :id FOR UPDATE'
            );
            $query->execute(['id' => $transactionId]);
            $transaction = $query->fetch();
            if (!$transaction) {
                $this->pdo->rollBack();
                api_response(['success' => false, 'message' => 'Transaksi tidak ditemukan.'], 404);
            }
            if ($transaction['status_pembayaran'] !== 'Belum Lunas') {
                $this->pdo->rollBack();
                api_response([
                    'success' => false,
                    'message' => $transaction['status_pembayaran'] === 'Dibatalkan'
                        ? 'Transaksi ini sudah dibatalkan.'
                        : 'Transaksi lunas tidak dapat dibatalkan.',
                ], 409);
            }

            $update = $this->pdo->prepare(
                "UPDATE transaksi
                 SET status_pembayaran = 'Dibatalkan',
                     dibatalkan_pada = NOW(),
                     dibatalkan_oleh = :user_id
                 WHERE id = :id AND status_pembayaran = 'Belum Lunas'"
            );
            $update->execute([
                'user_id' => $userId,
                'id' => $transactionId,
            ]);
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }

        api_response([
            'success' => true,
            'message' => 'Transaksi berhasil dibatalkan. Data tetap tersimpan.',
        ]);
    }
}
