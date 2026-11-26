using System;
using Microsoft.Win32;

namespace PlannerVaultViewer;

/// <summary>
/// Registers the plannervault:// URL scheme under HKEY_CURRENT_USER (no admin rights).
/// The browser uses it to hand a launch token to this app.
/// </summary>
public static class ProtocolRegistrar
{
    private const string Scheme = "plannervault";

    public static void EnsureRegistered(string exePath)
    {
        try
        {
            using var root = Registry.CurrentUser.CreateSubKey($@"Software\Classes\{Scheme}");
            var existing = root.GetValue("PV_ExePath") as string;
            if (string.Equals(existing, exePath, StringComparison.OrdinalIgnoreCase)) return;

            root.SetValue("", "URL:PlannerVault Protocol");
            root.SetValue("URL Protocol", "");
            root.SetValue("PV_ExePath", exePath);
            using (var icon = root.CreateSubKey("DefaultIcon"))
                icon.SetValue("", $"\"{exePath}\",0");
            using (var cmd = root.CreateSubKey(@"shell\open\command"))
                cmd.SetValue("", $"\"{exePath}\" \"%1\"");
        }
        catch { /* registration is best-effort; IT can also push it via GPO */ }
    }
}
