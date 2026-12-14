import { useState } from 'react';
import {
  Activity,
  CheckCircle2,
  Cpu,
  Database,
  Play,
  RefreshCw,
  RotateCcw,
  Save,
  ShieldAlert,
  Sparkles,
  Wifi,
  XCircle,
} from 'lucide-react';
import { HighlightedText } from '../../components/common/HighlightedText';
import { CATEGORY_MAP } from '../../mock-data/categories';
import { AnalyzeOutput, analyzeReviewWithAi, resolveProxiedAiUrl } from '../../services/aiService';
import { useAppStore } from '../../store/useAppStore';

export function AdminSettingsPage() {
  const aiSettings = useAppStore((s) => s.aiSettings);
  const health = useAppStore((s) => s.health);
  const products = useAppStore((s) => s.products);
  const reviews = useAppStore((s) => s.reviews);
  const orders = useAppStore((s) => s.orders);
  const updateAiSettings = useAppStore((s) => s.updateAiSettings);
  const refreshServicesHealth = useAppStore((s) => s.refreshServicesHealth);
  const resetDemoDataset = useAppStore((s) => s.resetDemoDataset);

  const [analyzeUrl, setAnalyzeUrl] = useState(aiSettings.analyzeEndpoint);
  const [healthUrl, setHealthUrl] = useState(aiSettings.healthEndpoint);
  const [fallbackEnabled, setFallbackEnabled] = useState(aiSettings.fallbackEnabled);

  const [pingLoading, setPingLoading] = useState(false);
  const [pingLatencyMs, setPingLatencyMs] = useState<number | null>(null);

  const [sampleText, setSampleText] = useState(
    'Máy chạy nhanh, màn hình sắc nét nhưng pin yếu và máy hơi nóng khi chơi game.'
  );
  const [testingAnalyze, setTestingAnalyze] = useState(false);
  const [testResult, setTestResult] = useState<AnalyzeOutput | null>(null);
  const [testError, setTestError] = useState<string | null>(null);

  const [confirmReset, setConfirmReset] = useState(false);

  const handleSaveSettings = (e: React.FormEvent) => {
    e.preventDefault();
    updateAiSettings({
      analyzeEndpoint: analyzeUrl.trim() || 'http://127.0.0.1:8000/v1/analyze',
      healthEndpoint: healthUrl.trim() || 'http://127.0.0.1:8000/health',
      fallbackEnabled,
    });
  };

  const handlePingHealth = async () => {
    setPingLoading(true);
    const t0 = performance.now();
    await refreshServicesHealth();
    setPingLatencyMs(Math.round(performance.now() - t0));
    setPingLoading(false);
  };

  const handleRunLiveTest = async () => {
    if (!sampleText.trim()) return;
    setTestingAnalyze(true);
    setTestError(null);
    setTestResult(null);

    try {
      const electronicsCat = CATEGORY_MAP['electronics'];
      const output = await analyzeReviewWithAi({
        text: sampleText.trim(),
        domain: electronicsCat.domain,
        topics: electronicsCat.topics,
        rating: 3,
        settings: {
          analyzeEndpoint: analyzeUrl.trim() || aiSettings.analyzeEndpoint,
          healthEndpoint: healthUrl.trim() || aiSettings.healthEndpoint,
          fallbackEnabled,
        },
      });
      setTestResult(output);
    } catch (err) {
      setTestError(
        err instanceof Error ? err.message : 'Không gọi được endpoint /v1/analyze.'
      );
    } finally {
      setTestingAnalyze(false);
    }
  };

  return (
    <div className="space-y-6 max-w-5xl">
      {/* Trạng thái trực tiếp của các tiến trình hệ thống */}
      <section className="grid grid-cols-1 md:grid-cols-2 gap-4">
        {/* Python FastAPI Card */}
        <div className="bg-white rounded-2xl border border-[#EEF2F6] p-5 flex items-start justify-between gap-4">
          <div className="flex items-start gap-3.5">
            <div
              className={`w-11 h-11 rounded-2xl flex items-center justify-center shrink-0 ${
                health.aiOnline ? 'bg-emerald-50 text-emerald-600' : 'bg-red-50 text-red-600'
              }`}
            >
              <Cpu className="w-5 h-5" />
            </div>
            <div>
              <div className="flex items-center gap-2">
                <h2 className="text-sm font-extrabold text-[#181A20]">
                  Python FastAPI AI Engine
                </h2>
                <span
                  className={`inline-flex items-center gap-1 text-[11px] font-bold px-2 py-0.5 rounded-full ${
                    health.aiOnline
                      ? 'bg-emerald-50 text-emerald-700'
                      : 'bg-red-50 text-red-700'
                  }`}
                >
                  {health.aiOnline ? (
                    <CheckCircle2 className="w-3 h-3" />
                  ) : (
                    <XCircle className="w-3 h-3" />
                  )}
                  {health.aiOnline ? 'Connected' : 'Disconnected'}
                </span>
              </div>
              <p className="text-xs text-slate-600 mt-1">{health.aiMessage}</p>
              <p className="text-[11px] text-slate-400 font-mono mt-1">
                Provider: {health.aiProvider} · Model: {health.aiModel}
                {pingLatencyMs !== null && ` · ${pingLatencyMs}ms`}
              </p>
            </div>
          </div>

          <button
            type="button"
            onClick={handlePingHealth}
            disabled={pingLoading}
            className="shrink-0 inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-[#A5E838] hover:bg-[#95d82c] text-[#181A20] text-xs font-extrabold transition"
          >
            <Wifi className={`w-3.5 h-3.5 ${pingLoading ? 'animate-ping' : ''}`} />
            {pingLoading ? 'Đang ping...' : 'Kiểm tra /health'}
          </button>
        </div>

        {/* MySQL / Storage Card */}
        <div className="bg-white rounded-2xl border border-[#EEF2F6] p-5 flex items-start justify-between gap-4">
          <div className="flex items-start gap-3.5">
            <div
              className={`w-11 h-11 rounded-2xl flex items-center justify-center shrink-0 ${
                health.dbOnline ? 'bg-emerald-50 text-emerald-600' : 'bg-amber-50 text-amber-600'
              }`}
            >
              <Database className="w-5 h-5" />
            </div>
            <div>
              <div className="flex items-center gap-2">
                <h2 className="text-sm font-extrabold text-[#181A20]">
                  MySQL Database & Store Persistence
                </h2>
                <span
                  className={`text-[11px] font-bold px-2 py-0.5 rounded-full ${
                    health.dbOnline
                      ? 'bg-emerald-50 text-emerald-700'
                      : 'bg-amber-50 text-amber-700'
                  }`}
                >
                  {health.dbOnline ? 'MySQL Active' : 'Local Store Active'}
                </span>
              </div>
              <p className="text-xs text-slate-600 mt-1">{health.dbMessage}</p>
              <p className="text-[11px] text-slate-400 mt-1">
                Hiện đang lưu: <strong>{products.length}</strong> sản phẩm ·{' '}
                <strong>{reviews.length}</strong> đánh giá · <strong>{orders.length}</strong> đơn
                hàng
              </p>
            </div>
          </div>
        </div>
      </section>

      {/* Cấu hình Endpoint Tiến trình AI & Chế độ Fallback */}
      <form
        onSubmit={handleSaveSettings}
        className="bg-white rounded-2xl border border-[#EEF2F6] p-6 space-y-5"
      >
        <div className="flex items-center gap-2.5 border-b border-[#EEF2F6] pb-4">
          <Activity className="w-5 h-5 text-[#65A30D]" />
          <div>
            <h2 className="text-base font-extrabold text-[#181A20]">
              Cấu hình Kết nối Tiến trình AI Phân tích Nội dung
            </h2>
            <p className="text-xs text-slate-500">
              Mọi URL trỏ tới <code className="font-mono">127.0.0.1:8000</code> được tự động định
              tuyến qua Vite Proxy (<code className="font-mono">/api/ai/*</code>) để loại bỏ hoàn
              toàn lỗi CORS mà không cần can thiệp mã nguồn Python.
            </p>
          </div>
        </div>

        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div>
            <label className="block text-xs font-bold text-slate-700 mb-1.5">
              Analyze Endpoint (`POST`)
            </label>
            <input
              type="text"
              value={analyzeUrl}
              onChange={(e) => setAnalyzeUrl(e.target.value)}
              placeholder="http://127.0.0.1:8000/v1/analyze"
              className="w-full px-3.5 py-2.5 rounded-xl bg-[#F7F9FB] border border-[#EEF2F6] text-xs font-mono text-slate-800 focus:outline-none focus:bg-white focus:ring-2 focus:ring-[#A5E838]"
            />
            <p className="text-[11px] text-slate-400 mt-1">
              Đường dẫn thực thi:{' '}
              <code className="font-mono text-slate-600">{resolveProxiedAiUrl(analyzeUrl)}</code>
            </p>
          </div>

          <div>
            <label className="block text-xs font-bold text-slate-700 mb-1.5">
              Health Check Endpoint (`GET`)
            </label>
            <input
              type="text"
              value={healthUrl}
              onChange={(e) => setHealthUrl(e.target.value)}
              placeholder="http://127.0.0.1:8000/health"
              className="w-full px-3.5 py-2.5 rounded-xl bg-[#F7F9FB] border border-[#EEF2F6] text-xs font-mono text-slate-800 focus:outline-none focus:bg-white focus:ring-2 focus:ring-[#A5E838]"
            />
            <p className="text-[11px] text-slate-400 mt-1">
              Đường dẫn thực thi:{' '}
              <code className="font-mono text-slate-600">{resolveProxiedAiUrl(healthUrl)}</code>
            </p>
          </div>
        </div>

        {/* Công tắc Offline Fallback */}
        <div className="p-4 rounded-2xl bg-[#F7F9FB] border border-[#EEF2F6] flex items-center justify-between gap-4">
          <div>
            <h3 className="text-sm font-bold text-slate-900">
              Chế độ Dự phòng Thuyết trình Offline (`fallbackEnabled`)
            </h3>
            <p className="text-xs text-slate-500 mt-0.5">
              Khi <strong>TẮT</strong>: Nếu tiến trình Python tạm dừng, đánh giá vẫn lưu vào CSDL
              nhưng hiển thị cảnh báo & nút <em>"Thử lại AI"</em>. Khi <strong>BẬT</strong>: Tự động
              kích hoạt bộ tách khía cạnh dự phòng phía trình duyệt nếu cổng `8000` không phản hồi.
            </p>
          </div>

          <button
            type="button"
            role="switch"
            aria-checked={fallbackEnabled}
            onClick={() => setFallbackEnabled((v) => !v)}
            className={`relative inline-flex h-7 w-12 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ${
              fallbackEnabled ? 'bg-[#A5E838]' : 'bg-slate-300'
            }`}
          >
            <span
              className={`pointer-events-none inline-block h-6 w-6 transform rounded-full bg-white shadow ring-0 transition duration-200 ${
                fallbackEnabled ? 'translate-x-5' : 'translate-x-0'
              }`}
            />
          </button>
        </div>

        <div className="flex items-center justify-end">
          <button
            type="submit"
            className="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-[#A5E838] hover:bg-[#95d82c] text-[#181A20] font-extrabold text-xs shadow-sm transition"
          >
            <Save className="w-4 h-4" />
            Lưu cấu hình AI Engine
          </button>
        </div>
      </form>

      {/* Phòng thử nghiệm trực tiếp tiến trình POST /v1/analyze */}
      <section className="bg-white rounded-2xl border border-[#EEF2F6] p-6 space-y-4">
        <div className="flex items-center justify-between gap-2">
          <div className="flex items-center gap-2">
            <Sparkles className="w-5 h-5 text-[#65A30D]" />
            <div>
              <h2 className="text-base font-extrabold text-[#181A20]">
                Kiểm thử Trực tiếp Tiến trình AI (`POST /v1/analyze`)
              </h2>
              <p className="text-xs text-slate-500">
                Gửi câu nhận xét đa sắc thái bất kỳ tới dịch vụ Python để kiểm chứng kết quả tách
                cặp khía cạnh & tọa độ bằng chứng `[start, end)`
              </p>
            </div>
          </div>

          <button
            type="button"
            onClick={handleRunLiveTest}
            disabled={testingAnalyze || !sampleText.trim()}
            className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#181A20] hover:bg-slate-800 text-white text-xs font-extrabold disabled:opacity-50 transition"
          >
            {testingAnalyze ? (
              <RefreshCw className="w-3.5 h-3.5 animate-spin text-[#A5E838]" />
            ) : (
              <Play className="w-3.5 h-3.5 text-[#A5E838]" />
            )}
            {testingAnalyze ? 'Đang gọi AI...' : 'Chạy thử /v1/analyze'}
          </button>
        </div>

        <textarea
          rows={2}
          value={sampleText}
          onChange={(e) => setSampleText(e.target.value)}
          className="w-full rounded-2xl border border-[#EEF2F6] bg-[#F7F9FB] focus:bg-white px-4 py-3 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#A5E838]"
        />

        {testError && (
          <div className="p-3.5 rounded-xl bg-red-50 border border-red-200 text-xs text-red-700 font-medium">
            {testError}
          </div>
        )}

        {testResult && (
          <div className="p-4 rounded-2xl bg-[#F7F9FB] border border-[#EEF2F6] space-y-3">
            <div className="flex flex-wrap items-center justify-between gap-2 text-xs">
              <span className="font-bold text-slate-800">
                Kết quả trả về từ{' '}
                <code className="px-1.5 py-0.5 rounded bg-white border border-[#EEF2F6]">
                  {testResult.provider} / {testResult.model}
                </code>{' '}
                trong <strong>{testResult.elapsedMs} ms</strong>
              </span>
              <span className="font-bold text-slate-600">
                Tổng câu: <strong>{testResult.overallSentiment}</strong> · Tách được{' '}
                <strong>{testResult.pairs.length}</strong> khía cạnh
              </span>
            </div>

            <div className="p-3.5 rounded-xl bg-white border border-[#EEF2F6] text-sm text-slate-800">
              <HighlightedText content={sampleText} pairs={testResult.pairs} />
            </div>

            <div className="flex flex-wrap gap-2">
              {testResult.pairs.map((p, idx) => (
                <div
                  key={idx}
                  className={`px-3 py-1.5 rounded-xl border text-xs font-bold ${
                    p.sentiment === 'Positive'
                      ? 'bg-emerald-50 text-emerald-800 border-emerald-200'
                      : p.sentiment === 'Negative'
                      ? 'bg-red-50 text-red-800 border-red-200'
                      : 'bg-amber-50 text-amber-800 border-amber-200'
                  }`}
                >
                  {p.topic} → {p.sentiment} | "{p.evidence}"{' '}
                  {p.start !== null && p.end !== null && (
                    <span className="font-mono opacity-70">
                      [{p.start}:{p.end}]
                    </span>
                  )}
                </div>
              ))}
            </div>
          </div>
        )}
      </section>

      {/* Quản trị Khôi phục dữ liệu mẫu */}
      <section className="bg-white rounded-2xl border border-[#EEF2F6] p-6 flex flex-wrap items-center justify-between gap-4">
        <div className="flex items-start gap-3 max-w-xl">
          <div className="w-10 h-10 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center shrink-0">
            <ShieldAlert className="w-5 h-5" />
          </div>
          <div>
            <h2 className="text-sm font-extrabold text-[#181A20]">
              Khôi phục Bộ dữ liệu Mẫu Chuẩn (Reset Demo Dataset)
            </h2>
            <p className="text-xs text-slate-500 mt-0.5">
              Đưa toàn bộ danh sách sản phẩm, giỏ hàng, đơn hàng đã mua và đánh giá về trạng thái
              dữ liệu mẫu phong phú ban đầu (25 sản phẩm trên 10 ngành hàng & 66 đánh giá đa sắc
              thái).
            </p>
          </div>
        </div>

        {!confirmReset ? (
          <button
            type="button"
            onClick={() => setConfirmReset(true)}
            className="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl border border-red-200 bg-red-50 hover:bg-red-100 text-red-700 text-xs font-extrabold transition"
          >
            <RotateCcw className="w-3.5 h-3.5" />
            Reset dữ liệu mẫu
          </button>
        ) : (
          <div className="flex items-center gap-2">
            <button
              type="button"
              onClick={() => setConfirmReset(false)}
              className="px-3 py-2 rounded-xl border border-[#EEF2F6] text-xs font-bold text-slate-600 hover:bg-slate-100"
            >
              Hủy
            </button>
            <button
              type="button"
              onClick={() => {
                resetDemoDataset();
                setConfirmReset(false);
              }}
              className="px-4 py-2 rounded-xl bg-red-600 hover:bg-red-700 text-white text-xs font-extrabold"
            >
              Xác nhận khôi phục gốc
            </button>
          </div>
        )}
      </section>
    </div>
  );
}
