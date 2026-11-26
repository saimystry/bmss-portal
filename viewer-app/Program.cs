using System;
using System.Collections.Generic;
using System.Windows.Forms;

namespace PlannerVaultViewer;

internal static class Program
{
    [STAThread]
    private static void Main(string[] args)
    {
        ApplicationConfiguration.Initialize();

        var exePath = Environment.ProcessPath ?? Application.ExecutablePath;
        ProtocolRegistrar.EnsureRegistered(exePath);
        if (args.Length == 1 && args[0] == "--register") return;
        AppConfig cfg;
        try { cfg = AppConfig.Load(); }
        catch (Exception)
        {
            MessageBox.Show("The viewer configuration could not be read. Please contact IT.", "PlannerVault Viewer",
                MessageBoxButtons.OK, MessageBoxIcon.Error);
            return;
        }

        // No argument → app opened directly. Show a short status window.
        if (args.Length == 0)
        {
            MessageBox.Show(
                "PlannerVault Viewer is installed.\n\nOpen a planner from the PlannerVault portal in your browser; " +
                "it will open here automatically.",
                "PlannerVault Viewer", MessageBoxButtons.OK, MessageBoxIcon.Information);
            return;
        }

        // Expect:  plannervault://open?token=...&api=...
        string? token = null, api = null;
        try
        {
            var uri = new Uri(args[0]);
            if (uri.Scheme == "plannervault" && uri.Host == "open")
            {
                var qs = ParseQuery(uri.Query);
                qs.TryGetValue("token", out token);
                qs.TryGetValue("api", out api);
            }
        }
        catch { /* handled below */ }

        if (string.IsNullOrWhiteSpace(token) || string.IsNullOrWhiteSpace(api) || !Uri.TryCreate(api, UriKind.Absolute, out var apiUri))
        {
            MessageBox.Show("This planner link is not valid. Please open the planner again from the portal.",
                "PlannerVault Viewer", MessageBoxButtons.OK, MessageBoxIcon.Warning);
            return;
        }

        if (!cfg.IsApiAllowed(apiUri))
        {
            MessageBox.Show("This planner link points to an unrecognised server and was blocked for safety.",
                "PlannerVault Viewer", MessageBoxButtons.OK, MessageBoxIcon.Error);
            return;
        }

        Application.Run(new MainForm(apiUri, token!));
    }

    private static Dictionary<string, string> ParseQuery(string query)
    {
        var dict = new Dictionary<string, string>(StringComparer.OrdinalIgnoreCase);
        query = query.TrimStart('?');
        foreach (var pair in query.Split('&', StringSplitOptions.RemoveEmptyEntries))
        {
            var i = pair.IndexOf('=');
            if (i < 0) continue;
            var k = Uri.UnescapeDataString(pair[..i]);
            var v = Uri.UnescapeDataString(pair[(i + 1)..]);
            dict[k] = v;
        }
        return dict;
    }
}
