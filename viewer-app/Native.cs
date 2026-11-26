using System;
using System.Diagnostics;
using System.Runtime.InteropServices;
using System.Windows.Forms;

namespace PlannerVaultViewer;

/// <summary>Win32 interop: exclude the window from screen capture + a keyboard guard.</summary>
public static class Native
{
    // --- Screen-capture exclusion ---
    [DllImport("user32.dll", SetLastError = true)]
    private static extern bool SetWindowDisplayAffinity(IntPtr hWnd, uint dwAffinity);

    private const uint WDA_NONE = 0x0;
    private const uint WDA_MONITOR = 0x1;
    private const uint WDA_EXCLUDEFROMCAPTURE = 0x11; // Win10 2004+ : window content shows blank in captures

    /// <summary>Makes the window render blank in screenshots / recordings / screen-sharing.</summary>
    public static bool ProtectWindow(IntPtr hWnd)
    {
        if (SetWindowDisplayAffinity(hWnd, WDA_EXCLUDEFROMCAPTURE)) return true;
        // Older Windows: fall back to the monitor-only affinity
        return SetWindowDisplayAffinity(hWnd, WDA_MONITOR);
    }

    public static void Unprotect(IntPtr hWnd) => SetWindowDisplayAffinity(hWnd, WDA_NONE);

    // --- Low-level keyboard guard (only while our window is in front) ---
    public delegate void KeyBlocked(string label);

    private const int WH_KEYBOARD_LL = 13;
    private const int WM_KEYDOWN = 0x0100;
    private const int WM_SYSKEYDOWN = 0x0104;

    private const int VK_SNAPSHOT = 0x2C; // Print Screen
    private const int VK_P = 0x50;
    private const int VK_S = 0x53;
    private const int VK_C = 0x43;
    private const int VK_LWIN = 0x5B, VK_RWIN = 0x5C;

    [StructLayout(LayoutKind.Sequential)]
    private struct KBDLLHOOKSTRUCT { public uint vkCode; public uint scanCode; public uint flags; public uint time; public IntPtr dwExtraInfo; }

    private delegate IntPtr HookProc(int nCode, IntPtr wParam, IntPtr lParam);

    [DllImport("user32.dll", SetLastError = true)] private static extern IntPtr SetWindowsHookEx(int idHook, HookProc lpfn, IntPtr hMod, uint dwThreadId);
    [DllImport("user32.dll", SetLastError = true)] private static extern bool UnhookWindowsHookEx(IntPtr hhk);
    [DllImport("user32.dll")] private static extern IntPtr CallNextHookEx(IntPtr hhk, int nCode, IntPtr wParam, IntPtr lParam);
    [DllImport("kernel32.dll")] private static extern IntPtr GetModuleHandle(string lpModuleName);
    [DllImport("user32.dll")] private static extern short GetAsyncKeyState(int vKey);

    private static IntPtr _hook = IntPtr.Zero;
    private static HookProc? _proc;        // keep a reference so the GC doesn't collect it
    private static Func<bool>? _isActive;  // true only when our window is foreground
    private static KeyBlocked? _onBlocked;

    public static void InstallKeyboardGuard(Func<bool> isActive, KeyBlocked onBlocked)
    {
        _isActive = isActive;
        _onBlocked = onBlocked;
        _proc = HookCallback;
        using var cur = Process.GetCurrentProcess();
        using var mod = cur.MainModule!;
        _hook = SetWindowsHookEx(WH_KEYBOARD_LL, _proc, GetModuleHandle(mod.ModuleName), 0);
    }

    public static void RemoveKeyboardGuard()
    {
        if (_hook != IntPtr.Zero) { UnhookWindowsHookEx(_hook); _hook = IntPtr.Zero; }
    }

    private static bool Down(int vk) => (GetAsyncKeyState(vk) & 0x8000) != 0;

    private static IntPtr HookCallback(int nCode, IntPtr wParam, IntPtr lParam)
    {
        if (nCode >= 0 && (wParam == WM_KEYDOWN || wParam == WM_SYSKEYDOWN) && (_isActive?.Invoke() ?? false))
        {
            var data = Marshal.PtrToStructure<KBDLLHOOKSTRUCT>(lParam);
            int vk = (int)data.vkCode;
            bool ctrl = Down(0x11), shift = Down(0x10), win = Down(VK_LWIN) || Down(VK_RWIN);

            string? label = vk switch
            {
                VK_SNAPSHOT => "Print Screen",
                VK_P when ctrl => "Print (Ctrl+P)",
                VK_S when ctrl => "Save (Ctrl+S)",
                VK_C when ctrl => "Copy (Ctrl+C)",
                VK_S when win && shift => "Snip (Win+Shift+S)",
                _ => null
            };

            if (label != null)
            {
                try { if (label == "Print Screen") Clipboard.Clear(); } catch { }
                _onBlocked?.Invoke(label);
                return (IntPtr)1; // swallow the key
            }
        }
        return CallNextHookEx(_hook, nCode, wParam, lParam);
    }
}
