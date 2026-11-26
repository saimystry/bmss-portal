using System;
using System.Drawing;
using System.Diagnostics;
using System.IO;
using System.Net;
using System.Net.Http;
using System.Text;
using System.Threading.Tasks;
using System.Windows.Forms;
using Microsoft.Web.WebView2.Core;
using Microsoft.Web.WebView2.WinForms;

namespace PlannerVaultViewer;

public sealed class MainForm : Form
{
    private readonly Uri _api;
    private readonly string _token;
    private const string ViewerOrigin = "https://viewer.plannervault.invalid";
    private static readonly TimeSpan OfflineGrace = TimeSpan.FromSeconds(75);
    private readonly WebView2 _web = new();
    private readonly Label _status = new();
    private readonly System.Windows.Forms.Timer _heartbeat = new();

    private ApiClient? _client;
    private bool _ready;
    private bool _protected;
    private bool _renderConfirmed;
    private bool _renderReporting;
    private bool _closing;
    private readonly Stopwatch _sinceHeartbeat = new();
    private DateTime _lastEvent = DateTime.MinValue;

    public MainForm(Uri api, string token)
    {
        _api = api; _token = token;

        Text = "PlannerVault Viewer";
        WindowState = FormWindowState.Maximized;
        StartPosition = FormStartPosition.CenterScreen;
        MinimumSize = new Size(900, 600);
        BackColor = Color.FromArgb(43, 47, 54);
        KeyPreview = true;

        _status.Dock = DockStyle.Fill;
        _status.TextAlign = ContentAlignment.MiddleCenter;
        _status.ForeColor = Color.White;
        _status.Font = new Font("Segoe UI", 12);
        _status.Text = "Opening planner…";
        Controls.Add(_status);

        _web.Dock = DockStyle.Fill;
        _web.Visible = false;
        Controls.Add(_web);

        Load += OnLoad;
        FormClosing += OnClosing;
    }

    protected override void OnHandleCreated(EventArgs e)
    {
        base.OnHandleCreated(e);
        _protected = Native.ProtectWindow(Handle);
        if (!_protected && _ready) HidePlanner("Capture protection could not be enabled.");
    }

    private async void OnLoad(object? sender, EventArgs e)
    {
        // Keyboard guard active only while this window is in front
        Native.InstallKeyboardGuard(() => _ready && (ContainsFocus || ActiveForm == this), OnKeyBlocked);

        _heartbeat.Interval = 15_000;
        _heartbeat.Tick += CheckAccessAsync;

        try
        {
            if (!_protected) throw new InvalidOperationException("Windows could not enable the viewer's capture protection.");
            _client = new ApiClient(_api);
            var info = await _client.RedeemAsync(_token);

            _status.Text = "Loading…";
            var firstPage = await _client.GetPageAsync(1);
            if (_closing) return;

            Text = $"{info.Subject} · {info.ClassName} — {info.Title}  [PlannerVault]";

            await InitWebViewAsync(ViewerPage.BuildHtml(firstPage.Count, info), firstPage);
            if (_closing) return;
            if (await _client.HeartbeatAsync(false) != HttpStatusCode.OK)
                throw new InvalidOperationException("Your access to this planner has expired.");
            if (_closing) return;
            _ready = true;
            _web.CoreWebView2.Navigate(ViewerOrigin + "/");
            _web.Visible = true;
            _status.Visible = false;
            _sinceHeartbeat.Restart();
            _heartbeat.Start();
        }
        catch (Exception ex)
        {
            if (!_closing) HidePlanner("Could not open the planner. " + ex.Message);
        }
    }

    private async Task InitWebViewAsync(string html, PlannerPage firstPage)
    {
        // Keep the WebView2 user data in the per-user temp area
        var udf = System.IO.Path.Combine(
            Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData), "PlannerVaultViewer", "wv2");
        var env = await CoreWebView2Environment.CreateAsync(null, udf);
        await _web.EnsureCoreWebView2Async(env);

        var s = _web.CoreWebView2.Settings;
        s.AreDefaultContextMenusEnabled = false;
        s.AreBrowserAcceleratorKeysEnabled = false; // kills Ctrl+P/S/F, F12, etc. inside the view
        s.IsStatusBarEnabled = false;
        s.AreDevToolsEnabled = false;
        s.IsZoomControlEnabled = true;
        s.IsGeneralAutofillEnabled = false;
        s.IsPasswordAutosaveEnabled = false;
        s.AreHostObjectsAllowed = false;

        _web.CoreWebView2.DownloadStarting += (_, ev) => { ev.Cancel = true; _ = LogAndToast("download_blocked", "Download blocked"); };
        _web.CoreWebView2.NewWindowRequested += (_, ev) => { ev.Handled = true; };
        _web.CoreWebView2.ContextMenuRequested += (_, ev) => ev.Handled = true;
        _web.CoreWebView2.WindowCloseRequested += (_, _) => Close();
        _web.CoreWebView2.AddWebResourceRequestedFilter("*", CoreWebView2WebResourceContext.All);
        byte[]? firstImage = firstPage.Jpeg;
        int pageCount = firstPage.Count;
        _web.CoreWebView2.WebResourceRequested += async (_, ev) =>
        {
            using var deferral = ev.GetDeferral();
            Stream? body = null;
            var mime = "text/plain";
            try
            {
                if (_ready && ev.Request.Uri == ViewerOrigin + "/")
                {
                    body = new MemoryStream(Encoding.UTF8.GetBytes(html));
                    mime = "text/html; charset=utf-8";
                }
                else if (_ready && _client != null && ev.Request.Uri.StartsWith(ViewerOrigin + "/page/", StringComparison.Ordinal)
                    && int.TryParse(ev.Request.Uri[(ViewerOrigin.Length + 6)..], out int page) && page > 0 && page <= pageCount)
                {
                    byte[] jpeg;
                    if (page == 1 && firstImage != null) { jpeg = firstImage; firstImage = null; }
                    else jpeg = (await _client.GetPageAsync(page)).Jpeg;
                    body = new MemoryStream(jpeg, writable: false);
                    mime = "image/jpeg";
                }
            }
            catch (HttpRequestException ex) when (ex.StatusCode is HttpStatusCode.Unauthorized or HttpStatusCode.Forbidden)
            {
                if (_ready) BeginInvoke(() => { if (_ready) HidePlanner("Your access to this planner ended."); });
            }
            catch (Exception ex) { Debug.WriteLine(ex); }
            if (_web.IsDisposed) { body?.Dispose(); return; }
            if (!_ready) { body?.Dispose(); body = null; }
            ev.Response = env.CreateWebResourceResponse(body ?? new MemoryStream(), body != null ? 200 : 404,
                body != null ? "OK" : "Not Found", "Cache-Control: no-store\r\nContent-Type: " + mime
                + "\r\nContent-Security-Policy: default-src 'none'; img-src 'self'; script-src 'unsafe-inline'; style-src 'unsafe-inline'; base-uri 'none'");
        };
        _web.CoreWebView2.WebMessageReceived += async (_, ev) =>
        {
            if (_ready && ev.Source == ViewerOrigin + "/" && ev.TryGetWebMessageAsString() == "rendered")
                await ReportRenderAsync();
        };
        _web.CoreWebView2.NavigationCompleted += (_, ev) =>
        {
            if (_ready && !ev.IsSuccess) HidePlanner("The viewer could not load the planner.");
        };
        _web.CoreWebView2.NavigationStarting += (_, ev) =>
        {
            ev.Cancel = ev.Uri != ViewerOrigin + "/";
        };
    }

    private bool _rendered;

    private async Task ReportRenderAsync()
    {
        _rendered = true;
        if (_renderConfirmed || _renderReporting || _client == null) return;
        _renderReporting = true;
        try { await _client.ConfirmRenderedAsync(); _renderConfirmed = true; }
        catch (HttpRequestException) { }
        catch (TaskCanceledException) { }
        finally { _renderReporting = false; }
    }

    private async void CheckAccessAsync(object? sender, EventArgs e)
    {
        if (!_ready || _client == null) return;
        _heartbeat.Stop();
        try
        {
            var status = await _client.HeartbeatAsync(false);
            if (status is HttpStatusCode.Unauthorized or HttpStatusCode.Forbidden)
                HidePlanner("Your access to this planner ended.");
            else if (status == HttpStatusCode.OK)
            {
                _sinceHeartbeat.Restart();
                if (_rendered) _ = ReportRenderAsync();
            }
        }
        catch (HttpRequestException) { }
        catch (TaskCanceledException) { }
        if (!_ready) return;
        if (_sinceHeartbeat.Elapsed >= OfflineGrace)
            HidePlanner("The viewer lost its connection to PlannerVault.");
        else _heartbeat.Start();
    }

    private void HidePlanner(string message)
    {
        _ready = false;
        _heartbeat.Stop();
        _web.Visible = false;
        _web.Dispose();
        Text = "PlannerVault Viewer";
        _status.Text = message + "\n\nGo back to the portal and open the planner again.";
        _status.Visible = true;
    }

    private void OnKeyBlocked(string label)
    {
        if (IsDisposed) return;
        BeginInvoke(() => _ = LogAndToast(MapType(label), label + " blocked"));
    }

    private static string MapType(string label) =>
        label.StartsWith("Print Screen") ? "printscreen_blocked" :
        label.StartsWith("Print") ? "print_blocked" :
        label.StartsWith("Save") ? "save_blocked" :
        label.StartsWith("Copy") ? "copy_blocked" :
        label.StartsWith("Snip") ? "snip_blocked" : "action_blocked";

    private async Task LogAndToast(string type, string message)
    {
        ShowToast(message);
        // throttle duplicate spam
        if ((DateTime.UtcNow - _lastEvent).TotalMilliseconds < 400) return;
        _lastEvent = DateTime.UtcNow;
        if (_client != null) await _client.LogEventAsync(type, message);
    }

    private void ShowToast(string message)
    {
        if (!_ready || _web.CoreWebView2 == null) return;
        var safe = message.Replace("\\", "\\\\").Replace("'", "\\'");
        try { _ = _web.CoreWebView2.ExecuteScriptAsync($"window.pvToast && pvToast('{safe}')"); } catch { }
    }

    private async void OnClosing(object? sender, FormClosingEventArgs e)
    {
        _closing = true;
        _ready = false;
        Native.RemoveKeyboardGuard();
        _heartbeat.Dispose();
        if (!_web.IsDisposed) _web.Visible = false;
        try { if (_client != null) await _client.HeartbeatAsync(true); }
        catch (HttpRequestException) { }
        catch (TaskCanceledException) { }
        finally { _client?.Dispose(); }
    }
}
