import React, { useEffect, useState } from 'react';
import { Head } from '@inertiajs/react';
import {
    ShoppingCart,
    Plus,
    Minus,
    Trash2,
    CheckCircle2,
    AlertTriangle,
    Package,
    Receipt,
    RefreshCw,
    FileText,
    Layers,
    Store,
    ArrowUpRight,
    Terminal,
    Check,
    X,
    TrendingUp,
    BarChart3,
    ClipboardList,
    Truck,
    Activity,
    Search,
    History,
    TrendingDown,
    AlertCircle,
    Box,
    DollarSign,
    LogOut,
    Settings,
    Menu,
    ChevronDown,
    ChevronUp,
    Filter,
} from 'lucide-react';

type Page = 'pos' | 'dashboard' | 'riwayat' | 'persediaan' | 'produk';

interface Product {
    id: number;
    sku: string;
    name: string;
    harga: number;
    stock: number;
    minimum_stock: number;
}

interface CartItem {
    product: Product;
    quantity: number;
}

interface TransactionResult {
    success: boolean;
    data?: any;
    error?: {
        type?: string;
        title?: string;
        status?: number;
        detail?: string;
        instance?: string;
        invalid_params?: Array<{ name: string; reason: string }>;
    };
}

interface SaleTransaction {
    transaction_id: string;
    total_price: number;
    payment_method?: string;
    payment_amount?: number;
    change_amount?: number;
    discount?: number;
    tax_amount?: number;
    items: Array<{
        sku: string;
        name: string;
        quantity: number;
        price: number;
        subtotal: number;
    }>;
    created_at: string;
}

type PaymentMethod = 'cash' | 'qris';

const MEMBER_DISCOUNT_PERCENT = 10;
const TAX_PERCENT = 11;

interface StockStatus {
    sku: string;
    name: string;
    stock: number;
    minimum_stock: number;
    status: 'out_of_stock' | 'low_stock' | 'healthy';
    inventory_value: number;
}

interface ReorderOrder {
    id: number;
    sku: string;
    product_name: string;
    quantity: number;
    status: string;
    supplier?: string;
    notes?: string;
    created_at: string;
}

export default function Welcome({ products: initialProducts = [] }: { products?: Product[] }) {
    const [currentPage, setCurrentPage] = useState<Page>('pos');
    const [mobileMenuOpen, setMobileMenuOpen] = useState(false);

    // POS State
    const [products, setProducts] = useState<Product[]>(initialProducts);
    const [cart, setCart] = useState<CartItem[]>([]);
    const [search, setSearch] = useState('');
    const [loading, setLoading] = useState(false);
    const [result, setResult] = useState<TransactionResult | null>(null);
    const [showCurlModal, setShowCurlModal] = useState(false);

    // Payment State
    const [paymentMethod, setPaymentMethod] = useState<PaymentMethod>('cash');
    const [cashReceived, setCashReceived] = useState<string>('');
    const [memberDiscount, setMemberDiscount] = useState(false);
    const [applyTax, setApplyTax] = useState(false);
    const [showQrisModal, setShowQrisModal] = useState(false);

    // Dashboard State
    const [salesReport, setSalesReport] = useState<any>(null);
    const [stockReport, setStockReport] = useState<any>(null);
    const [reportLoading, setReportLoading] = useState(false);

    // Riwayat State
    const [transactions, setTransactions] = useState<SaleTransaction[]>([]);
    const [riwayatLoading, setRiwayatLoading] = useState(false);
    const [selectedTransaction, setSelectedTransaction] = useState<SaleTransaction | null>(null);

    // Persediaan State
    const [stockStatus, setStockStatus] = useState<StockStatus[]>([]);
    const [persediaanLoading, setPersediaanLoading] = useState(false);

    // Produk State
    const [produkLoading, setProdukLoading] = useState(false);
    const [showTambahProduk, setShowTambahProduk] = useState(false);
    const [newProduct, setNewProduct] = useState({ sku: '', name: '', harga: '', stock: '', minimum_stock: '' });
    const [tambahError, setTambahError] = useState('');

    useEffect(() => {
        if (currentPage === 'dashboard') loadReports();
        if (currentPage === 'riwayat') loadRiwayat();
        if (currentPage === 'persediaan') loadPersediaan();
        if (currentPage === 'produk') loadProduk();
    }, [currentPage]);

    // Filter produk
    const filteredProducts = products.filter(
        (p) =>
            p.name.toLowerCase().includes(search.toLowerCase()) ||
            p.sku.toLowerCase().includes(search.toLowerCase())
    );

    // Keranjang aksi
    const addToCart = (product: Product) => {
        if (product.stock <= 0) return;
        setCart((prev) => {
            const existing = prev.find((item) => item.product.sku === product.sku);
            if (existing) {
                if (existing.quantity >= product.stock) return prev;
                return prev.map((item) =>
                    item.product.sku === product.sku
                        ? { ...item, quantity: item.quantity + 1 }
                        : item
                );
            }
            return [...prev, { product, quantity: 1 }];
        });
    };

    const updateQuantity = (sku: string, delta: number) => {
        setCart((prev) =>
            prev
                .map((item) => {
                    if (item.product.sku === sku) {
                        const newQty = item.quantity + delta;
                        if (newQty <= 0) return null;
                        if (newQty > item.product.stock) return item;
                        return { ...item, quantity: newQty };
                    }
                    return item;
                })
                .filter(Boolean) as CartItem[]
        );
    };

    const removeFromCart = (sku: string) => {
        setCart((prev) => prev.filter((item) => item.product.sku !== sku));
    };

    const totalBayar = cart.reduce((acc, item) => acc + item.product.harga * item.quantity, 0);

    // Perhitungan diskon, pajak, dan total akhir (harus sama dengan backend)
    const discountAmount = memberDiscount
        ? Math.floor((totalBayar * MEMBER_DISCOUNT_PERCENT) / 100)
        : 0;
    const taxBase = Math.max(0, totalBayar - discountAmount);
    const taxAmount = applyTax ? Math.floor((taxBase * TAX_PERCENT) / 100) : 0;
    const grandTotal = taxBase + taxAmount;
    const cashValue = parseInt(cashReceived) || 0;
    const changeAmount = paymentMethod === 'cash' ? Math.max(0, cashValue - grandTotal) : 0;
    const cashSufficient = paymentMethod !== 'cash' || cashValue >= grandTotal;

    // Reload produk dari backend REST API
    const reloadProducts = async () => {
        setLoading(true);
        try {
            const res = await fetch('/api/v1/produk');
            const data = await res.json();
            if (Array.isArray(data)) {
                setProducts(data);
            }
        } catch (e) {
            console.error('Gagal memuat produk', e);
        } finally {
            setLoading(false);
        }
    };

    // Eksekusi Transaksi POS ke REST API
    const handleCheckout = async () => {
        if (cart.length === 0 || loading) return;

        // Validasi uang tunai sebelum mengirim request
        if (paymentMethod === 'cash' && cashValue < grandTotal) {
            setResult({
                success: false,
                error: {
                    type: 'about:blank',
                    title: 'Uang Tidak Cukup',
                    status: 422,
                    detail: `Uang diterima Rp ${cashValue.toLocaleString('id-ID')}, total tagihan Rp ${grandTotal.toLocaleString('id-ID')}.`,
                },
            });
            return;
        }

        setLoading(true);

        const payload = {
            items: cart.map((item) => ({
                sku: item.product.sku,
                quantity: item.quantity,
            })),
            payment_method: paymentMethod,
            member_discount: memberDiscount,
            apply_tax: applyTax,
            ...(paymentMethod === 'cash' ? { cash_received: cashValue } : {}),
        };

        try {
            const res = await fetch('/api/v1/transaksi', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json, application/problem+json',
                },
                body: JSON.stringify(payload),
            });

            const json = await res.json();

            if (res.status === 201) {
                setResult({
                    success: true,
                    data: json,
                });
                setCart([]);
                setCashReceived('');
                setMemberDiscount(false);
                setApplyTax(false);
                setPaymentMethod('cash');
                await reloadProducts();
                setCurrentPage('riwayat');
            } else {
                setResult({
                    success: false,
                    error: json,
                });
            }
        } catch (err: any) {
            setResult({
                success: false,
                error: {
                    title: 'Network Error',
                    status: 500,
                    detail: err.message || 'Gagal terhubung ke backend server.',
                },
            });
        } finally {
            setLoading(false);
        }
    };

    // Load laporan
    const loadReports = async () => {
        setReportLoading(true);
        try {
            const [salesRes, stockRes] = await Promise.all([
                fetch('/api/v1/reports/sales'),
                fetch('/api/v1/reports/stock'),
            ]);
            const salesData = await salesRes.json();
            const stockData = await stockRes.json();
            setSalesReport(salesData);
            setStockReport(stockData);
        } catch (e) {
            console.error('Gagal memuat laporan', e);
        } finally {
            setReportLoading(false);
        }
    };

    // Load riwayat transaksi
    const loadRiwayat = async () => {
        setRiwayatLoading(true);
        try {
            const res = await fetch('/api/v1/transaksi');
            const data = await res.json();
            if (Array.isArray(data.data)) {
                setTransactions(data.data);
            }
        } catch (e) {
            console.error('Gagal memuat riwayat', e);
        } finally {
            setRiwayatLoading(false);
        }
    };

    // Load persediaan
    const loadPersediaan = async () => {
        setPersediaanLoading(true);
        try {
            const res = await fetch('/api/v1/persediaan/monitor');
            const data = await res.json();
            if (Array.isArray(data.data)) {
                setStockStatus(data.data);
            }
        } catch (e) {
            console.error('Gagal memuat persediaan', e);
        } finally {
            setPersediaanLoading(false);
        }
    };

    // Load produk
    const loadProduk = async () => {
        setProdukLoading(true);
        try {
            const res = await fetch('/api/v1/produk');
            const data = await res.json();
            if (Array.isArray(data)) {
                setProducts(data);
            }
        } catch (e) {
            console.error('Gagal memuat produk', e);
        } finally {
            setProdukLoading(false);
        }
    };

    // Tambah produk baru
    const handleTambahProduk = async (e: React.FormEvent) => {
        e.preventDefault();
        setTambahError('');

        const payload = {
            sku: newProduct.sku,
            name: newProduct.name,
            harga: parseInt(newProduct.harga),
            stock: parseInt(newProduct.stock),
            minimum_stock: parseInt(newProduct.minimum_stock) || 5,
        };

        try {
            const res = await fetch('/api/v1/produk', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                },
                body: JSON.stringify(payload),
            });

            if (res.ok) {
                setShowTambahProduk(false);
                setNewProduct({ sku: '', name: '', harga: '', stock: '', minimum_stock: '' });
                await reloadProducts();
            } else {
                const err = await res.json();
                setTambahError(err.detail || 'Gagal menambahkan produk');
            }
        } catch (err) {
            setTambahError('Network error');
        }
    };

    // Navigasi menu
    const navItems = [
        { id: 'pos', label: 'Kasir', icon: ShoppingCart },
        { id: 'dashboard', label: 'Dashboard', icon: BarChart3 },
        { id: 'riwayat', label: 'Riwayat', icon: History },
        { id: 'persediaan', label: 'Persediaan', icon: Box },
        { id: 'produk', label: 'Produk', icon: Package },
    ];

    return (
        <div className="min-h-screen bg-slate-50 text-slate-800 font-sans">
            <Head title="Kasir Digital & Inventori — Warung Pak Hendy" />

            {/* Top Navbar */}
            <header className="sticky top-0 z-30 bg-white border-b border-slate-200 shadow-sm">
                <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
                    <div className="flex items-center gap-3">
                        <div className="bg-emerald-600 text-white p-2 rounded-lg shadow-sm">
                            <Store className="w-5 h-5" />
                        </div>
                        <div>
                            <h1 className="font-bold text-lg text-slate-900 leading-tight">
                                Warung Kelontong Pak Hendy
                            </h1>
                            <p className="text-xs text-slate-500 hidden sm:block">
                                Sistem Terdistribusi Kasir Digital & Supply Chain (Kelompok 67)
                            </p>
                        </div>
                    </div>

                    {/* Desktop Nav */}
                    <nav className="hidden md:flex items-center gap-1">
                        {navItems.map((item) => (
                            <button
                                key={item.id}
                                onClick={() => setCurrentPage(item.id as Page)}
                                className={`inline-flex items-center gap-1.5 px-3 py-2 text-sm font-medium rounded-lg transition ${
                                    currentPage === item.id
                                        ? 'bg-emerald-50 text-emerald-700'
                                        : 'text-slate-600 hover:bg-slate-100'
                                }`}
                            >
                                <item.icon className="w-4 h-4" />
                                <span>{item.label}</span>
                            </button>
                        ))}
                    </nav>

                    <div className="flex items-center gap-2">
                        <button
                            onClick={() => setShowCurlModal(true)}
                            className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-md border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 transition"
                        >
                            <Terminal className="w-3.5 h-3.5" />
                            <span>cURL Demo</span>
                        </button>
                        <a
                            href="/laporan-integrasi-warung-pak-hendy.pdf"
                            target="_blank"
                            rel="noreferrer"
                            className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200 hover:bg-emerald-100 transition"
                        >
                            <FileText className="w-3.5 h-3.5" />
                            <span>Dokumen PDF</span>
                            <ArrowUpRight className="w-3 h-3" />
                        </a>
                    </div>
                </div>
            </header>

            {/* Mobile Nav Toggle */}
            <div className="md:hidden bg-white border-b border-slate-200 px-4 py-2">
                <div className="flex gap-2 overflow-x-auto">
                    {navItems.map((item) => (
                        <button
                            key={item.id}
                            onClick={() => setCurrentPage(item.id as Page)}
                            className={`inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg transition whitespace-nowrap ${
                                currentPage === item.id
                                    ? 'bg-emerald-50 text-emerald-700'
                                    : 'text-slate-600 hover:bg-slate-100'
                            }`}
                        >
                            <item.icon className="w-3.5 h-3.5" />
                            <span>{item.label}</span>
                        </button>
                    ))}
                </div>
            </div>

            {/* Architecture Banner */}
            <div className="bg-slate-900 text-slate-200 px-4 py-2.5 text-xs">
                <div className="max-w-7xl mx-auto flex flex-wrap items-center justify-between gap-2">
                    <div className="flex items-center gap-4">
                        <span className="flex items-center gap-1.5 text-emerald-400 font-medium">
                            <span className="w-2 h-2 rounded-full bg-emerald-400 animate-pulse" />
                            REST API: Sinkron (201 / 409 / 422)
                        </span>
                        <span className="hidden sm:inline-block text-slate-500">•</span>
                        <span className="flex items-center gap-1.5 text-amber-300 font-medium">
                            <Layers className="w-3.5 h-3.5" />
                            RabbitMQ: Asinkron
                        </span>
                    </div>
                    <div className="text-slate-400">
                        Pessimistic Locking &bull; RFC 9457 Problem Details
                    </div>
                </div>
            </div>

            {/* Main Content */}
            <main className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
                {/* POS PAGE */}
                {currentPage === 'pos' && (
                    <div className="grid grid-cols-1 lg:grid-cols-12 gap-6">
                        {/* Catalog Section (8 cols) */}
                        <div className="lg:col-span-8 flex flex-col gap-4">
                            {/* Search & Actions Bar */}
                            <div className="bg-white p-4 rounded-xl border border-slate-200 shadow-sm flex flex-col sm:flex-row gap-3 items-center justify-between">
                                <div className="relative w-full sm:w-80">
                                    <Search className="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400" />
                                    <input
                                        type="text"
                                        placeholder="Cari SKU atau nama barang..."
                                        value={search}
                                        onChange={(e) => setSearch(e.target.value)}
                                        className="w-full pl-10 pr-3.5 py-2 text-sm bg-slate-50 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500"
                                    />
                                </div>
                                <div className="flex items-center gap-2 w-full sm:w-auto justify-end">
                                    <button
                                        onClick={reloadProducts}
                                        disabled={loading}
                                        className="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-medium text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-lg transition"
                                    >
                                        <RefreshCw className={`w-3.5 h-3.5 ${loading ? 'animate-spin' : ''}`} />
                                        <span>Sync Stok</span>
                                    </button>
                                    <span className="text-xs text-slate-500 font-medium">
                                        {filteredProducts.length} Produk
                                    </span>
                                </div>
                            </div>

                            {/* Product Cards Grid */}
                            <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-4">
                                {filteredProducts.map((p) => {
                                    const isLow = p.stock > 0 && p.stock <= p.minimum_stock;
                                    const isOut = p.stock <= 0;
                                    const inCart = cart.find((i) => i.product.sku === p.sku);

                                    return (
                                        <div
                                            key={p.sku}
                                            className="bg-white rounded-xl border border-slate-200 p-4 shadow-sm hover:shadow-md transition flex flex-col justify-between"
                                        >
                                            <div>
                                                <div className="flex items-start justify-between gap-2 mb-2">
                                                    <span className="font-mono text-xs font-semibold px-2 py-0.5 rounded bg-slate-100 text-slate-700">
                                                        {p.sku}
                                                    </span>
                                                    {isOut ? (
                                                        <span className="inline-flex items-center gap-1 text-[11px] font-semibold px-2 py-0.5 rounded-full bg-rose-100 text-rose-700">
                                                            Habis
                                                        </span>
                                                    ) : isLow ? (
                                                        <span className="inline-flex items-center gap-1 text-[11px] font-semibold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800">
                                                            Ambang Stok ({p.stock})
                                                        </span>
                                                    ) : (
                                                        <span className="inline-flex items-center gap-1 text-[11px] font-semibold px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700">
                                                            Stok: {p.stock}
                                                        </span>
                                                    )}
                                                </div>

                                                <h3 className="font-semibold text-slate-900 text-sm leading-snug mb-1">
                                                    {p.name}
                                                </h3>
                                                <p className="text-base font-bold text-emerald-700 mb-3">
                                                    Rp {p.harga.toLocaleString('id-ID')}
                                                </p>
                                            </div>

                                            <div className="pt-2 border-t border-slate-100 flex items-center justify-between">
                                                <span className="text-[11px] text-slate-400">
                                                    Min. Reorder: {p.minimum_stock}
                                                </span>
                                                <button
                                                    onClick={() => addToCart(p)}
                                                    disabled={isOut}
                                                    className={`inline-flex items-center gap-1 px-3 py-1.5 text-xs font-medium rounded-lg transition ${
                                                        isOut
                                                            ? 'bg-slate-100 text-slate-400 cursor-not-allowed'
                                                            : inCart
                                                            ? 'bg-emerald-600 text-white hover:bg-emerald-700'
                                                            : 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100 border border-emerald-200'
                                                    }`}
                                                >
                                                    <Plus className="w-3.5 h-3.5" />
                                                    <span>{inCart ? `Tambah (${inCart.quantity})` : 'Pilih'}</span>
                                                </button>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        </div>

                        {/* Cart & Checkout Panel (4 cols) */}
                        <div className="lg:col-span-4">
                            <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-4 sticky top-24 flex flex-col h-[calc(100vh-8rem)]">
                                <div className="flex items-center justify-between pb-3 border-b border-slate-200 mb-3">
                                    <div className="flex items-center gap-2">
                                        <ShoppingCart className="w-4 h-4 text-emerald-600" />
                                        <h2 className="font-bold text-sm text-slate-900">Keranjang Kasir</h2>
                                    </div>
                                    {cart.length > 0 && (
                                        <button
                                            onClick={() => setCart([])}
                                            className="text-xs text-rose-600 hover:text-rose-700 font-medium"
                                        >
                                            Kosongkan
                                        </button>
                                    )}
                                </div>

                                {/* Cart Items List */}
                                <div className="flex-1 overflow-y-auto space-y-2.5 pr-1">
                                    {cart.length === 0 ? (
                                        <div className="h-full flex flex-col items-center justify-center text-center p-6 text-slate-400">
                                            <Package className="w-10 h-10 mb-2 stroke-1" />
                                            <p className="text-sm font-medium">Keranjang masih kosong</p>
                                            <p className="text-xs text-slate-400 mt-1">
                                                Pilih barang dari katalog untuk memulai transaksi kasir.
                                            </p>
                                        </div>
                                    ) : (
                                        cart.map((item) => (
                                            <div
                                                key={item.product.sku}
                                                className="p-3 bg-slate-50 border border-slate-200 rounded-lg flex flex-col gap-2"
                                            >
                                                <div className="flex items-start justify-between">
                                                    <div>
                                                        <span className="font-mono text-[10px] text-slate-500 font-medium">
                                                            {item.product.sku}
                                                        </span>
                                                        <p className="text-xs font-medium text-slate-800 leading-tight">
                                                            {item.product.name}
                                                        </p>
                                                        <p className="text-xs text-emerald-700 font-semibold mt-0.5">
                                                            Rp {(item.product.harga * item.quantity).toLocaleString('id-ID')}
                                                        </p>
                                                    </div>
                                                    <button
                                                        onClick={() => removeFromCart(item.product.sku)}
                                                        className="text-slate-400 hover:text-rose-500 p-1"
                                                    >
                                                        <Trash2 className="w-3.5 h-3.5" />
                                                    </button>
                                                </div>

                                                <div className="flex items-center justify-between pt-1 border-t border-slate-200/60 text-xs">
                                                    <span className="text-[11px] text-slate-500">
                                                        @ Rp {item.product.harga.toLocaleString('id-ID')}
                                                    </span>
                                                    <div className="flex items-center gap-1.5">
                                                        <button
                                                            onClick={() => updateQuantity(item.product.sku, -1)}
                                                            className="w-6 h-6 rounded bg-white border border-slate-300 flex items-center justify-center text-slate-700 hover:bg-slate-100"
                                                        >
                                                            <Minus className="w-3 h-3" />
                                                        </button>
                                                        <span className="w-6 text-center font-bold text-slate-800">
                                                            {item.quantity}
                                                        </span>
                                                        <button
                                                            onClick={() => updateQuantity(item.product.sku, 1)}
                                                            disabled={item.quantity >= item.product.stock}
                                                            className={`w-6 h-6 rounded border flex items-center justify-center ${
                                                                item.quantity >= item.product.stock
                                                                    ? 'bg-slate-100 border-slate-200 text-slate-300 cursor-not-allowed'
                                                                    : 'bg-white border-slate-300 text-slate-700 hover:bg-slate-100'
                                                            }`}
                                                        >
                                                            <Plus className="w-3 h-3" />
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                        ))
                                    )}
                                </div>

                                {/* Summary, Discounts, Taxes & Payment Method */}
                                <div className="pt-3 border-t border-slate-200 mt-2 space-y-2.5">
                                    {/* Breakdown Rincian */}
                                    <div className="space-y-1 text-xs">
                                        <div className="flex justify-between text-slate-600">
                                            <span>Subtotal</span>
                                            <span>Rp {totalBayar.toLocaleString('id-ID')}</span>
                                        </div>

                                        {/* Toggle Diskon Member */}
                                        <label className="flex items-center justify-between cursor-pointer py-0.5 hover:bg-slate-50 px-1 rounded">
                                            <span className="flex items-center gap-1.5 text-slate-700">
                                                <input
                                                    type="checkbox"
                                                    checked={memberDiscount}
                                                    onChange={(e) => setMemberDiscount(e.target.checked)}
                                                    className="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500"
                                                />
                                                Diskon Member (10%)
                                            </span>
                                            {memberDiscount && (
                                                <span className="font-medium text-emerald-700">
                                                    - Rp {discountAmount.toLocaleString('id-ID')}
                                                </span>
                                            )}
                                        </label>

                                        {/* Toggle Pajak PPN */}
                                        <label className="flex items-center justify-between cursor-pointer py-0.5 hover:bg-slate-50 px-1 rounded">
                                            <span className="flex items-center gap-1.5 text-slate-700">
                                                <input
                                                    type="checkbox"
                                                    checked={applyTax}
                                                    onChange={(e) => setApplyTax(e.target.checked)}
                                                    className="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500"
                                                />
                                                PPN 11%
                                            </span>
                                            {applyTax && (
                                                <span className="font-medium text-slate-800">
                                                    + Rp {taxAmount.toLocaleString('id-ID')}
                                                </span>
                                            )}
                                        </label>
                                    </div>

                                    {/* Grand Total */}
                                    <div className="flex items-center justify-between pt-1 border-t border-slate-100 text-sm">
                                        <span className="text-slate-800 font-bold">Total Tagihan</span>
                                        <span className="text-lg font-extrabold text-emerald-700">
                                            Rp {grandTotal.toLocaleString('id-ID')}
                                        </span>
                                    </div>

                                    {/* Pilihan Metode Pembayaran */}
                                    <div className="pt-1">
                                        <label className="block text-[11px] font-semibold text-slate-600 uppercase mb-1">
                                            Metode Pembayaran
                                        </label>
                                        <div className="grid grid-cols-2 gap-1.5">
                                            <button
                                                type="button"
                                                onClick={() => setPaymentMethod('cash')}
                                                className={`py-1.5 px-3 rounded-lg text-xs font-semibold border transition flex items-center justify-center gap-1.5 ${
                                                    paymentMethod === 'cash'
                                                        ? 'bg-emerald-600 text-white border-emerald-600 shadow-xs'
                                                        : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'
                                                }`}
                                            >
                                                <DollarSign className="w-3.5 h-3.5" />
                                                <span>Tunai</span>
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    setPaymentMethod('qris');
                                                    setShowQrisModal(true);
                                                }}
                                                className={`py-1.5 px-3 rounded-lg text-xs font-semibold border transition flex items-center justify-center gap-1.5 ${
                                                    paymentMethod === 'qris'
                                                        ? 'bg-emerald-600 text-white border-emerald-600 shadow-xs'
                                                        : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'
                                                }`}
                                            >
                                                <Terminal className="w-3.5 h-3.5" />
                                                <span>QRIS</span>
                                            </button>
                                        </div>
                                    </div>

                                    {/* Input Tunai & Hitung Kembalian */}
                                    {paymentMethod === 'cash' ? (
                                        <div className="space-y-1 pt-1 bg-slate-50 p-2 rounded-lg border border-slate-200">
                                            <label className="block text-[11px] font-medium text-slate-600">
                                                Uang Diterima (Rp)
                                            </label>
                                            <input
                                                type="number"
                                                placeholder={`Min. ${grandTotal.toLocaleString('id-ID')}`}
                                                value={cashReceived}
                                                onChange={(e) => setCashReceived(e.target.value)}
                                                className="w-full px-2.5 py-1.5 text-sm bg-white border border-slate-300 rounded-md focus:outline-none focus:ring-2 focus:ring-emerald-500 font-mono"
                                            />
                                            {/* Quick buttons */}
                                            <div className="flex gap-1 pt-0.5">
                                                {[grandTotal, Math.ceil(grandTotal / 10000) * 10000, Math.ceil(grandTotal / 50000) * 50000, 100000]
                                                    .filter((v, i, a) => v >= grandTotal && a.indexOf(v) === i)
                                                    .slice(0, 3)
                                                    .map((v) => (
                                                        <button
                                                            key={v}
                                                            type="button"
                                                            onClick={() => setCashReceived(v.toString())}
                                                            className="text-[10px] bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 px-2 py-0.5 rounded"
                                                        >
                                                            Rp {v.toLocaleString('id-ID')}
                                                        </button>
                                                    ))}
                                            </div>
                                            <div className="flex justify-between items-center text-xs pt-1 border-t border-slate-200">
                                                <span className="text-slate-600">Kembalian:</span>
                                                <span className={`font-bold ${changeAmount > 0 ? 'text-emerald-700' : 'text-slate-500'}`}>
                                                    Rp {changeAmount.toLocaleString('id-ID')}
                                                </span>
                                            </div>
                                        </div>
                                    ) : (
                                        <div className="p-2 bg-emerald-50 border border-emerald-200 rounded-lg text-xs text-emerald-800 flex items-center justify-between">
                                            <span>Metode QRIS dipilih</span>
                                            <button
                                                type="button"
                                                onClick={() => setShowQrisModal(true)}
                                                className="text-emerald-700 underline font-semibold"
                                            >
                                                Lihat QR
                                            </button>
                                        </div>
                                    )}

                                    <button
                                        onClick={handleCheckout}
                                        disabled={cart.length === 0 || loading || (paymentMethod === 'cash' && !cashSufficient)}
                                        className={`w-full py-2.5 px-4 rounded-lg font-medium text-sm flex items-center justify-center gap-2 transition shadow-sm ${
                                            cart.length === 0 || loading || (paymentMethod === 'cash' && !cashSufficient)
                                                ? 'bg-slate-200 text-slate-400 cursor-not-allowed'
                                                : 'bg-emerald-600 hover:bg-emerald-700 text-white'
                                        }`}
                                    >
                                        {loading ? (
                                            <>
                                                <RefreshCw className="w-4 h-4 animate-spin" />
                                                <span>Memproses Transaksi...</span>
                                            </>
                                        ) : (
                                            <>
                                                <Receipt className="w-4 h-4" />
                                                <span>
                                                    Bayar ({paymentMethod.toUpperCase()}) &bull; Rp {grandTotal.toLocaleString('id-ID')}
                                                </span>
                                            </>
                                        )}
                                    </button>
                                    <p className="text-[10px] text-center text-slate-400">
                                        POST /api/v1/transaksi (Pessimistic Lock & Outbox)
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                )}

                {/* DASHBOARD PAGE */}
                {currentPage === 'dashboard' && (
                    <div className="space-y-6">
                        <div className="flex items-center justify-between">
                            <h2 className="text-xl font-bold text-slate-900">Dashboard Penjualan</h2>
                            <button
                                onClick={loadReports}
                                disabled={reportLoading}
                                className="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-medium text-emerald-700 bg-emerald-50 hover:bg-emerald-100 rounded-lg transition"
                            >
                                <RefreshCw className={`w-3.5 h-3.5 ${reportLoading ? 'animate-spin' : ''}`} />
                                <span>Refresh</span>
                            </button>
                        </div>

                        {reportLoading ? (
                            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                                {[...Array(4)].map((_, i) => (
                                    <div key={i} className="bg-white rounded-xl border border-slate-200 p-4 h-24 animate-pulse" />
                                ))}
                            </div>
                        ) : (
                            <>
                                {/* Stats Cards */}
                                <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                                    <div className="bg-gradient-to-br from-emerald-500 to-emerald-600 rounded-xl p-4 text-white shadow-lg">
                                        <div className="flex items-center justify-between">
                                            <div>
                                                <p className="text-emerald-100 text-xs font-medium">Total Pendapatan</p>
                                                <p className="text-2xl font-bold mt-1">
                                                    Rp {(salesReport?.total_revenue || 0).toLocaleString('id-ID')}
                                                </p>
                                            </div>
                                            <div className="w-10 h-10 bg-white/20 rounded-lg flex items-center justify-center">
                                                <DollarSign className="w-5 h-5" />
                                            </div>
                                        </div>
                                        <div className="mt-3 text-xs text-emerald-100">
                                            {salesReport?.total_transactions || 0} transaksi
                                        </div>
                                    </div>

                                    <div className="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
                                        <div className="flex items-center justify-between">
                                            <div>
                                                <p className="text-slate-500 text-xs font-medium">Total Produk</p>
                                                <p className="text-2xl font-bold text-slate-900 mt-1">
                                                    {stockReport?.total_products || 0}
                                                </p>
                                            </div>
                                            <div className="w-10 h-10 bg-blue-50 rounded-lg flex items-center justify-center">
                                                <Package className="w-5 h-5 text-blue-600" />
                                            </div>
                                        </div>
                                        <div className="mt-3 text-xs text-slate-500">
                                            {stockReport?.total_units || 0} unit stok
                                        </div>
                                    </div>

                                    <div className="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
                                        <div className="flex items-center justify-between">
                                            <div>
                                                <p className="text-slate-500 text-xs font-medium">Nilai Inventori</p>
                                                <p className="text-2xl font-bold text-slate-900 mt-1">
                                                    Rp {(stockReport?.stock_value || 0).toLocaleString('id-ID')}
                                                </p>
                                            </div>
                                            <div className="w-10 h-10 bg-purple-50 rounded-lg flex items-center justify-center">
                                                <TrendingUp className="w-5 h-5 text-purple-600" />
                                            </div>
                                        </div>
                                        <div className="mt-3 text-xs text-slate-500">
                                            {stockReport?.low_stock_count || 0} produk ambang batas
                                        </div>
                                    </div>

                                    <div className="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
                                        <div className="flex items-center justify-between">
                                            <div>
                                                <p className="text-slate-500 text-xs font-medium">Stok Habis</p>
                                                <p className="text-2xl font-bold text-rose-600 mt-1">
                                                    {stockReport?.out_of_stock_count || 0}
                                                </p>
                                            </div>
                                            <div className="w-10 h-10 bg-rose-50 rounded-lg flex items-center justify-center">
                                                <AlertCircle className="w-5 h-5 text-rose-600" />
                                            </div>
                                        </div>
                                        <div className="mt-3 text-xs text-slate-500">
                                            Butuh restok segera
                                        </div>
                                    </div>
                                </div>

                                {/* Top Products Chart */}
                                <div className="bg-white rounded-xl border border-slate-200 p-6 shadow-sm">
                                    <h3 className="font-bold text-slate-900 mb-4">Produk Terlaris</h3>
                                    <div className="space-y-3">
                                        {(salesReport?.top_products || []).slice(0, 5).map((product: any, idx: number) => (
                                            <div key={product.sku} className="flex items-center gap-4">
                                                <span className="text-xs font-bold text-slate-400 w-6">#{idx + 1}</span>
                                                <div className="flex-1">
                                                    <div className="flex items-center justify-between mb-1">
                                                        <span className="text-sm font-medium text-slate-700">{product.name || product.sku}</span>
                                                        <span className="text-sm font-bold text-slate-900">{product.quantity_sold} unit</span>
                                                    </div>
                                                    <div className="h-2 bg-slate-100 rounded-full overflow-hidden">
                                                        <div
                                                            className="h-full bg-emerald-500 rounded-full"
                                                            style={{ width: `${Math.min(100, (product.quantity_sold / (salesReport?.top_products?.[0]?.quantity_sold || 1)) * 100)}%` }}
                                                        />
                                                    </div>
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            </>
                        )}
                    </div>
                )}

                {/* RIWAYAT PAGE */}
                {currentPage === 'riwayat' && (
                    <div className="space-y-4">
                        <div className="flex items-center justify-between">
                            <h2 className="text-xl font-bold text-slate-900">Riwayat Transaksi</h2>
                            <button
                                onClick={loadRiwayat}
                                disabled={riwayatLoading}
                                className="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-medium text-emerald-700 bg-emerald-50 hover:bg-emerald-100 rounded-lg transition"
                            >
                                <RefreshCw className={`w-3.5 h-3.5 ${riwayatLoading ? 'animate-spin' : ''}`} />
                                <span>Refresh</span>
                            </button>
                        </div>

                        {riwayatLoading ? (
                            <div className="bg-white rounded-xl border border-slate-200 p-8 text-center">
                                <RefreshCw className="w-8 h-8 mx-auto text-slate-400 animate-spin mb-2" />
                                <p className="text-sm text-slate-500">Memuat riwayat transaksi...</p>
                            </div>
                        ) : transactions.length === 0 ? (
                            <div className="bg-white rounded-xl border border-slate-200 p-12 text-center">
                                <History className="w-12 h-12 mx-auto text-slate-300 mb-3" />
                                <p className="text-sm font-medium text-slate-600">Belum ada transaksi</p>
                                <p className="text-xs text-slate-400 mt-1">Transaksi akan muncul setelah Anda melakukan pembelian.</p>
                            </div>
                        ) : (
                            <div className="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
                                <div className="overflow-x-auto">
                                    <table className="w-full text-sm">
                                        <thead className="bg-slate-50 border-b border-slate-200">
                                            <tr>
                                                <th className="px-4 py-3 text-left text-xs font-semibold text-slate-600">Waktu</th>
                                                <th className="px-4 py-3 text-left text-xs font-semibold text-slate-600">ID Transaksi</th>
                                                <th className="px-4 py-3 text-right text-xs font-semibold text-slate-600">Total</th>
                                                <th className="px-4 py-3 text-left text-xs font-semibold text-slate-600">Item</th>
                                                <th className="px-4 py-3 text-center text-xs font-semibold text-slate-600">Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-slate-100">
                                            {transactions.map((txn) => (
                                                <tr key={txn.transaction_id} className="hover:bg-slate-50 transition">
                                                    <td className="px-4 py-3 text-slate-600">
                                                        {new Date(txn.created_at).toLocaleString('id-ID')}
                                                    </td>
                                                    <td className="px-4 py-3 font-mono text-xs text-slate-500">
                                                        {txn.transaction_id.slice(0, 12)}...
                                                    </td>
                                                    <td className="px-4 py-3 text-right font-bold text-emerald-700">
                                                        Rp {txn.total_price.toLocaleString('id-ID')}
                                                    </td>
                                                    <td className="px-4 py-3 text-slate-600">
                                                        {txn.items.length} barang
                                                    </td>
                                                    <td className="px-4 py-3 text-center">
                                                        <button
                                                            onClick={() => setSelectedTransaction(txn)}
                                                            className="text-emerald-600 hover:text-emerald-700 text-xs font-medium"
                                                        >
                                                            Detail
                                                        </button>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        )}

                        {/* Transaction Detail Modal */}
                        {selectedTransaction && (
                            <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
                                <div className="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-slate-200">
                                    <div className="flex items-center justify-between pb-3 border-b border-slate-200">
                                        <h3 className="font-bold text-sm text-slate-900">Detail Transaksi</h3>
                                        <button onClick={() => setSelectedTransaction(null)} className="text-slate-400 hover:text-slate-600">
                                            <X className="w-4 h-4" />
                                        </button>
                                    </div>
                                    <div className="mt-4 space-y-2 text-xs">
                                        <div className="flex justify-between">
                                            <span className="text-slate-500">Transaction ID:</span>
                                            <span className="font-mono text-slate-800">{selectedTransaction.transaction_id}</span>
                                        </div>
                                        <div className="flex justify-between">
                                            <span className="text-slate-500">Waktu:</span>
                                            <span className="text-slate-800">
                                                {new Date(selectedTransaction.created_at).toLocaleString('id-ID')}
                                            </span>
                                        </div>
                                        <div className="pt-2 border-t border-slate-100 mt-2">
                                            <p className="font-semibold text-slate-700 mb-2">Item:</p>
                                            {selectedTransaction.items.map((item) => (
                                                <div key={item.sku} className="flex justify-between py-1">
                                                    <span className="text-slate-600">{item.name} x{item.quantity}</span>
                                                    <span className="font-medium text-slate-800">Rp {(item.subtotal).toLocaleString('id-ID')}</span>
                                                </div>
                                            ))}
                                        </div>
                                        <div className="flex justify-between pt-2 border-t border-slate-100 font-bold">
                                            <span className="text-slate-700">Total</span>
                                            <span className="text-emerald-700">Rp {selectedTransaction.total_price.toLocaleString('id-ID')}</span>
                                        </div>
                                    </div>
                                    <button
                                        onClick={() => setSelectedTransaction(null)}
                                        className="mt-5 w-full py-2 bg-slate-900 hover:bg-slate-800 text-white rounded-lg text-xs font-semibold"
                                    >
                                        Tutup
                                    </button>
                                </div>
                            </div>
                        )}
                    </div>
                )}

                {/* PERSEDIAAN PAGE */}
                {currentPage === 'persediaan' && (
                    <div className="space-y-4">
                        <div className="flex items-center justify-between">
                            <h2 className="text-xl font-bold text-slate-900">Monitor Persediaan</h2>
                            <button
                                onClick={loadPersediaan}
                                disabled={persediaanLoading}
                                className="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-medium text-emerald-700 bg-emerald-50 hover:bg-emerald-100 rounded-lg transition"
                            >
                                <RefreshCw className={`w-3.5 h-3.5 ${persediaanLoading ? 'animate-spin' : ''}`} />
                                <span>Refresh</span>
                            </button>
                        </div>

                        {persediaanLoading ? (
                            <div className="bg-white rounded-xl border border-slate-200 p-8 text-center">
                                <RefreshCw className="w-8 h-8 mx-auto text-slate-400 animate-spin mb-2" />
                                <p className="text-sm text-slate-500">Memuat data persediaan...</p>
                            </div>
                        ) : (
                            <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                                {/* Summary Cards */}
                                <div className="bg-emerald-50 border border-emerald-200 rounded-xl p-4">
                                    <div className="flex items-center gap-3">
                                        <div className="w-10 h-10 bg-emerald-100 rounded-lg flex items-center justify-center">
                                            <Box className="w-5 h-5 text-emerald-600" />
                                        </div>
                                        <div>
                                            <p className="text-xs text-emerald-600 font-medium">Total Produk</p>
                                            <p className="text-2xl font-bold text-emerald-700">
                                                {stockStatus.length}
                                            </p>
                                        </div>
                                    </div>
                                </div>
                                <div className="bg-amber-50 border border-amber-200 rounded-xl p-4">
                                    <div className="flex items-center gap-3">
                                        <div className="w-10 h-10 bg-amber-100 rounded-lg flex items-center justify-center">
                                            <AlertTriangle className="w-5 h-5 text-amber-600" />
                                        </div>
                                        <div>
                                            <p className="text-xs text-amber-600 font-medium">Stok Rendah</p>
                                            <p className="text-2xl font-bold text-amber-700">
                                                {stockStatus.filter(s => s.status === 'low_stock').length}
                                            </p>
                                        </div>
                                    </div>
                                </div>
                                <div className="bg-rose-50 border border-rose-200 rounded-xl p-4">
                                    <div className="flex items-center gap-3">
                                        <div className="w-10 h-10 bg-rose-100 rounded-lg flex items-center justify-center">
                                            <AlertCircle className="w-5 h-5 text-rose-600" />
                                        </div>
                                        <div>
                                            <p className="text-xs text-rose-600 font-medium">Stok Habis</p>
                                            <p className="text-2xl font-bold text-rose-700">
                                                {stockStatus.filter(s => s.status === 'out_of_stock').length}
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        )}

                        {/* Product Stock Table */}
                        <div className="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead className="bg-slate-50 border-b border-slate-200">
                                        <tr>
                                            <th className="px-4 py-3 text-left text-xs font-semibold text-slate-600">SKU</th>
                                            <th className="px-4 py-3 text-left text-xs font-semibold text-slate-600">Nama Produk</th>
                                            <th className="px-4 py-3 text-right text-xs font-semibold text-slate-600">Stok</th>
                                            <th className="px-4 py-3 text-right text-xs font-semibold text-slate-600">Min. Reorder</th>
                                            <th className="px-4 py-3 text-center text-xs font-semibold text-slate-600">Status</th>
                                            <th className="px-4 py-3 text-right text-xs font-semibold text-slate-600">Nilai Inventori</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {stockStatus.map((item) => (
                                            <tr key={item.sku} className="hover:bg-slate-50 transition">
                                                <td className="px-4 py-3 font-mono text-xs text-slate-500">{item.sku}</td>
                                                <td className="px-4 py-3 font-medium text-slate-800">{item.name}</td>
                                                <td className="px-4 py-3 text-right font-bold text-slate-700">{item.stock}</td>
                                                <td className="px-4 py-3 text-right text-slate-500">{item.minimum_stock}</td>
                                                <td className="px-4 py-3 text-center">
                                                    <span className={`inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold ${
                                                        item.status === 'healthy' ? 'bg-emerald-100 text-emerald-700' :
                                                        item.status === 'low_stock' ? 'bg-amber-100 text-amber-800' :
                                                        'bg-rose-100 text-rose-700'
                                                    }`}>
                                                        {item.status === 'healthy' ? 'Sehat' :
                                                         item.status === 'low_stock' ? 'Rendah' :
                                                         'Habis'}
                                                    </span>
                                                </td>
                                                <td className="px-4 py-3 text-right text-slate-600">
                                                    Rp {item.inventory_value.toLocaleString('id-ID')}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                )}

                {/* PRODUK PAGE */}
                {currentPage === 'produk' && (
                    <div className="space-y-4">
                        <div className="flex items-center justify-between">
                            <h2 className="text-xl font-bold text-slate-900">Manajemen Produk</h2>
                            <button
                                onClick={() => setShowTambahProduk(true)}
                                className="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-medium text-white bg-emerald-600 hover:bg-emerald-700 rounded-lg transition"
                            >
                                <Plus className="w-3.5 h-3.5" />
                                <span>Tambah Produk</span>
                            </button>
                        </div>

                        {produkLoading ? (
                            <div className="bg-white rounded-xl border border-slate-200 p-8 text-center">
                                <RefreshCw className="w-8 h-8 mx-auto text-slate-400 animate-spin mb-2" />
                                <p className="text-sm text-slate-500">Memuat data produk...</p>
                            </div>
                        ) : (
                            <div className="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
                                <div className="overflow-x-auto">
                                    <table className="w-full text-sm">
                                        <thead className="bg-slate-50 border-b border-slate-200">
                                            <tr>
                                                <th className="px-4 py-3 text-left text-xs font-semibold text-slate-600">SKU</th>
                                                <th className="px-4 py-3 text-left text-xs font-semibold text-slate-600">Nama Produk</th>
                                                <th className="px-4 py-3 text-right text-xs font-semibold text-slate-600">Harga</th>
                                                <th className="px-4 py-3 text-right text-xs font-semibold text-slate-600">Stok</th>
                                                <th className="px-4 py-3 text-center text-xs font-semibold text-slate-600">Status</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-slate-100">
                                            {products.map((p) => {
                                                const isLow = p.stock > 0 && p.stock <= p.minimum_stock;
                                                const isOut = p.stock <= 0;
                                                return (
                                                    <tr key={p.sku} className="hover:bg-slate-50 transition">
                                                        <td className="px-4 py-3 font-mono text-xs text-slate-500">{p.sku}</td>
                                                        <td className="px-4 py-3 font-medium text-slate-800">{p.name}</td>
                                                        <td className="px-4 py-3 text-right font-bold text-slate-700">
                                                            Rp {p.harga.toLocaleString('id-ID')}
                                                        </td>
                                                        <td className="px-4 py-3 text-right font-bold text-slate-700">{p.stock}</td>
                                                        <td className="px-4 py-3 text-center">
                                                            <span className={`inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold ${
                                                                isOut ? 'bg-rose-100 text-rose-700' :
                                                                isLow ? 'bg-amber-100 text-amber-800' :
                                                                'bg-emerald-100 text-emerald-700'
                                                            }`}>
                                                                {isOut ? 'Habis' : isLow ? 'Rendah' : 'Tersedia'}
                                                            </span>
                                                        </td>
                                                    </tr>
                                                );
                                            })}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        )}
                    </div>
                )}
            </main>

            {/* Modal Hasil Transaksi */}
            {result && (
                <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
                    <div className="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-slate-200 animate-in fade-in zoom-in-95 duration-150">
                        {result.success ? (
                            <div>
                                <div className="w-12 h-12 bg-emerald-100 text-emerald-600 rounded-full flex items-center justify-center mb-3">
                                    <CheckCircle2 className="w-6 h-6" />
                                </div>
                                <span className="font-mono text-xs font-semibold px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200">
                                    HTTP 201 Created
                                </span>
                                <h3 className="text-lg font-bold text-slate-900 mt-2">
                                    Transaksi Penjualan Berhasil
                                </h3>
                                <p className="text-xs text-slate-500 mt-1">
                                    Stok fisik telah dipotong dengan transaksi ACID. Jika stok berada di bawah ambang batas, outbox event otomatis diterbitkan ke RabbitMQ.
                                </p>

                                <div className="mt-4 p-3 bg-slate-50 border border-slate-200 rounded-lg text-xs space-y-1.5 font-mono">
                                    <div className="flex justify-between">
                                        <span className="text-slate-500">Transaction ID:</span>
                                        <span className="font-semibold text-slate-800">
                                            {result.data?.transaction?.transaction_id?.slice(0, 18)}...
                                        </span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-slate-500">Total Harga:</span>
                                        <span className="font-bold text-emerald-700">
                                            Rp {result.data?.transaction?.total_price?.toLocaleString('id-ID')}
                                        </span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-slate-500">Jumlah Item:</span>
                                        <span>{result.data?.transaction?.items?.length || 0} barang</span>
                                    </div>
                                </div>

                                <button
                                    onClick={() => setResult(null)}
                                    className="mt-5 w-full py-2 bg-slate-900 hover:bg-slate-800 text-white rounded-lg text-xs font-semibold"
                                >
                                    Tutup Struk
                                </button>
                            </div>
                        ) : (
                            <div>
                                <div className="w-12 h-12 bg-rose-100 text-rose-600 rounded-full flex items-center justify-center mb-3">
                                    <AlertTriangle className="w-6 h-6" />
                                </div>
                                <span className="font-mono text-xs font-semibold px-2 py-0.5 rounded bg-rose-50 text-rose-700 border border-rose-200">
                                    RFC 9457 Problem Details (Status {result.error?.status || 409})
                                </span>
                                <h3 className="text-lg font-bold text-slate-900 mt-2">
                                    {result.error?.title || 'Transaksi Ditolak'}
                                </h3>
                                <p className="text-xs text-slate-600 mt-1">
                                    {result.error?.detail || 'Terjadi konflik ketersediaan stok fisik.'}
                                </p>

                                <div className="mt-4 p-3 bg-rose-50/60 border border-rose-200 rounded-lg text-xs space-y-1 font-mono text-rose-900">
                                    <p><strong>Type:</strong> {result.error?.type || 'about:blank'}</p>
                                    <p><strong>Status:</strong> {result.error?.status || 409}</p>
                                    {result.error?.instance && (
                                        <p className="truncate"><strong>Instance:</strong> {result.error.instance}</p>
                                    )}
                                </div>

                                <button
                                    onClick={() => setResult(null)}
                                    className="mt-5 w-full py-2 bg-slate-900 hover:bg-slate-800 text-white rounded-lg text-xs font-semibold"
                                >
                                    Kembali ke Kasir
                                </button>
                            </div>
                        )}
                    </div>
                </div>
            )}

            {/* Modal Tambah Produk */}
            {showTambahProduk && (
                <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
                    <div className="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-slate-200">
                        <div className="flex items-center justify-between pb-3 border-b border-slate-200">
                            <h3 className="font-bold text-sm text-slate-900">Tambah Produk Baru</h3>
                            <button onClick={() => setShowTambahProduk(false)} className="text-slate-400 hover:text-slate-600">
                                <X className="w-4 h-4" />
                            </button>
                        </div>
                        <form onSubmit={handleTambahProduk} className="mt-4 space-y-3">
                            <div>
                                <label className="block text-xs font-medium text-slate-700 mb-1">SKU</label>
                                <input
                                    type="text"
                                    value={newProduct.sku}
                                    onChange={(e) => setNewProduct({...newProduct, sku: e.target.value})}
                                    className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-500"
                                    placeholder="Contoh: MYK-001"
                                    required
                                />
                            </div>
                            <div>
                                <label className="block text-xs font-medium text-slate-700 mb-1">Nama Produk</label>
                                <input
                                    type="text"
                                    value={newProduct.name}
                                    onChange={(e) => setNewProduct({...newProduct, name: e.target.value})}
                                    className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-500"
                                    placeholder="Nama produk"
                                    required
                                />
                            </div>
                            <div className="grid grid-cols-2 gap-3">
                                <div>
                                    <label className="block text-xs font-medium text-slate-700 mb-1">Harga</label>
                                    <input
                                        type="number"
                                        value={newProduct.harga}
                                        onChange={(e) => setNewProduct({...newProduct, harga: e.target.value})}
                                        className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-500"
                                        placeholder="0"
                                        required
                                    />
                                </div>
                                <div>
                                    <label className="block text-xs font-medium text-slate-700 mb-1">Stok Awal</label>
                                    <input
                                        type="number"
                                        value={newProduct.stock}
                                        onChange={(e) => setNewProduct({...newProduct, stock: e.target.value})}
                                        className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-500"
                                        placeholder="0"
                                        required
                                    />
                                </div>
                            </div>
                            <div>
                                <label className="block text-xs font-medium text-slate-700 mb-1">Min. Reorder (opsional)</label>
                                <input
                                    type="number"
                                    value={newProduct.minimum_stock}
                                    onChange={(e) => setNewProduct({...newProduct, minimum_stock: e.target.value})}
                                    className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-500"
                                    placeholder="5"
                                />
                            </div>
                            {tambahError && (
                                <p className="text-xs text-rose-600">{tambahError}</p>
                            )}
                            <div className="flex gap-2 pt-2">
                                <button
                                    type="button"
                                    onClick={() => setShowTambahProduk(false)}
                                    className="flex-1 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg text-xs font-semibold"
                                >
                                    Batal
                                </button>
                                <button
                                    type="submit"
                                    className="flex-1 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-xs font-semibold"
                                >
                                    Simpan
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {/* Modal QRIS Payment */}
            {showQrisModal && (
                <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
                    <div className="bg-white rounded-2xl max-w-sm w-full p-6 shadow-2xl border border-slate-200 text-center">
                        <div className="flex items-center justify-between pb-3 border-b border-slate-200 mb-4">
                            <h3 className="font-bold text-sm text-slate-900">Scan QRIS Pembayaran</h3>
                            <button onClick={() => setShowQrisModal(false)} className="text-slate-400 hover:text-slate-600">
                                <X className="w-4 h-4" />
                            </button>
                        </div>
                        <div className="bg-slate-50 border border-slate-200 rounded-xl p-6 flex flex-col items-center justify-center space-y-3">
                            <div className="w-48 h-48 bg-white border-2 border-slate-300 rounded-lg flex items-center justify-center shadow-inner p-2">
                                <div className="w-full h-full border-4 border-dashed border-slate-400 rounded flex flex-col items-center justify-center text-slate-500 font-mono text-[10px]">
                                    <Store className="w-10 h-10 text-emerald-600 mb-1" />
                                    <span>WARUNG KELONTONG</span>
                                    <span className="font-bold text-slate-800 text-xs mt-1">PAK HENDY</span>
                                    <span className="text-[9px] text-slate-400 mt-0.5">QRIS NATIONAL STANDARD</span>
                                </div>
                            </div>
                            <div>
                                <p className="text-xs text-slate-500">Total Pembayaran:</p>
                                <p className="text-lg font-bold text-emerald-700">Rp {grandTotal.toLocaleString('id-ID')}</p>
                            </div>
                        </div>
                        <p className="text-[11px] text-slate-500 mt-4 mb-4">
                            Silakan scan QR di atas menggunakan GoPay, OVO, DANA, BCA Mobile, atau QRIS banking lainnya.
                        </p>
                        <button
                            onClick={() => setShowQrisModal(false)}
                            className="w-full py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-xs font-semibold shadow-sm"
                        >
                            Konfirmasi Pembayaran QRIS Selesai
                        </button>
                    </div>
                </div>
            )}

            {/* Modal cURL Demo Commands */}
            {showCurlModal && (
                <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
                    <div className="bg-white rounded-2xl max-w-xl w-full p-6 shadow-2xl border border-slate-200 max-h-[85vh] overflow-y-auto">
                        <div className="flex items-center justify-between pb-3 border-b border-slate-200">
                            <div className="flex items-center gap-2">
                                <Terminal className="w-4 h-4 text-emerald-600" />
                                <h3 className="font-bold text-sm text-slate-900">
                                    cURL Snippet untuk Demo 4 Menit Dosen
                                </h3>
                            </div>
                            <button onClick={() => setShowCurlModal(false)} className="text-slate-400 hover:text-slate-600">
                                <X className="w-4 h-4" />
                            </button>
                        </div>

                        <div className="space-y-4 mt-4 text-xs font-mono">
                            <div>
                                <p className="font-sans font-semibold text-slate-700 mb-1">
                                    1. Demo Request Sukses (201 Created):
                                </p>
                                <pre className="p-3 bg-slate-900 text-emerald-400 rounded-lg overflow-x-auto whitespace-pre">
{`curl -X POST "http://localhost:8090/api/v1/transaksi" \\
  -H "Content-Type: application/json" \\
  -d '{"items": [{"sku": "MYK-001", "quantity": 1}]}'`}
                                </pre>
                            </div>

                            <div>
                                <p className="font-sans font-semibold text-slate-700 mb-1">
                                    2. Demo Request Gagal Stok Kurang (409 Conflict):
                                </p>
                                <pre className="p-3 bg-slate-900 text-amber-300 rounded-lg overflow-x-auto whitespace-pre">
{`curl -X POST "http://localhost:8090/api/v1/transaksi" \\
  -H "Content-Type: application/json" \\
  -d '{"items": [{"sku": "MYK-001", "quantity": 9999}]}'`}
                                </pre>
                            </div>

                            <div>
                                <p className="font-sans font-semibold text-slate-700 mb-1">
                                    3. Eksekusi Seluruh Feature Test:
                                </p>
                                <pre className="p-3 bg-slate-900 text-slate-200 rounded-lg overflow-x-auto whitespace-pre">
{`php artisan test`}
                                </pre>
                            </div>
                        </div>

                        <button
                            onClick={() => setShowCurlModal(false)}
                            className="mt-5 w-full py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg text-xs font-semibold"
                        >
                            Tutup
                        </button>
                    </div>
                </div>
            )}
        </div>
    );
}
