import { AlertCircle, CheckCircle2, Info, TriangleAlert, X } from 'lucide-react';
import { useAppStore } from '../../store/useAppStore';

export function ToastContainer() {
  const toasts = useAppStore((s) => s.toasts);
  const dismissToast = useAppStore((s) => s.dismissToast);

  if (toasts.length === 0) return null;

  return (
    <div className="fixed top-5 right-5 z-[100] flex flex-col gap-2.5 max-w-md w-full pointer-events-none px-4 sm:px-0">
      {toasts.map((t) => {
        const styles =
          t.type === 'error'
            ? 'bg-red-600 text-white border-red-700'
            : t.type === 'success'
            ? 'bg-emerald-600 text-white border-emerald-700'
            : t.type === 'warning'
            ? 'bg-amber-500 text-slate-950 border-amber-600'
            : 'bg-[#181A20] text-white border-slate-700';

        const Icon =
          t.type === 'error'
            ? AlertCircle
            : t.type === 'success'
            ? CheckCircle2
            : t.type === 'warning'
            ? TriangleAlert
            : Info;

        return (
          <div
            key={t.id}
            role="alert"
            className={`pointer-events-auto flex items-start gap-3 px-4 py-3.5 rounded-xl border shadow-xl transition-all ${styles}`}
          >
            <Icon className="w-5 h-5 shrink-0 mt-0.5" />
            <div className="flex-1 min-w-0">
              <p className="text-sm font-semibold leading-snug">{t.title}</p>
              {t.description && (
                <p className="text-xs opacity-90 mt-0.5 leading-relaxed">{t.description}</p>
              )}
            </div>
            <button
              type="button"
              onClick={() => dismissToast(t.id)}
              className="opacity-80 hover:opacity-100 p-0.5 rounded"
              aria-label="Đóng thông báo"
            >
              <X className="w-4 h-4" />
            </button>
          </div>
        );
      })}
    </div>
  );
}
