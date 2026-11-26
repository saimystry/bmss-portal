using System;
using System.Collections.Generic;
using System.Net;
using System.Net.Http;
using System.Text.Json;
using System.Threading.Tasks;

namespace PlannerVaultViewer;

public sealed record RedeemResult(string Title, string Subject, string ClassName, int Version);
public sealed record PlannerPage(int Count, byte[] Jpeg);

public sealed class ApiClient : IDisposable
{
    private readonly HttpClient _http = new(new HttpClientHandler { AllowAutoRedirect = false });
    private readonly Uri _api;
    private string _session = "";

    public ApiClient(Uri api)
    {
        _api = api;
        _http.Timeout = TimeSpan.FromSeconds(15);
        _http.MaxResponseContentBufferSize = 5 * 1048576;
        _http.DefaultRequestHeaders.Add("X-Device-Uid", DeviceId.Get());
        _http.DefaultRequestHeaders.Add("X-Machine", Uri.EscapeDataString(Environment.MachineName));
        _http.DefaultRequestHeaders.Add("X-Win-User", Uri.EscapeDataString(Environment.UserName));
        _http.DefaultRequestHeaders.Add("X-App-Version", typeof(ApiClient).Assembly.GetName().Version!.ToString(3));
    }

    private async Task<HttpResponseMessage> SendAsync(HttpMethod method, string action, Dictionary<string, string>? fields = null)
    {
        using var request = new HttpRequestMessage(method, new UriBuilder(_api) { Query = "action=" + action }.Uri);
        if (_session.Length > 0) request.Headers.Add("X-Session", _session);
        if (fields != null) request.Content = new FormUrlEncodedContent(fields);
        return await _http.SendAsync(request);
    }

    public async Task<RedeemResult> RedeemAsync(string token)
    {
        using var response = await SendAsync(HttpMethod.Post, "redeem", new() { ["token"] = token });
        using var doc = JsonDocument.Parse(await response.Content.ReadAsStringAsync());
        var root = doc.RootElement;
        if (!response.IsSuccessStatusCode || !root.GetProperty("ok").GetBoolean())
            throw new InvalidOperationException(root.TryGetProperty("error", out var error) ? error.GetString() : "Could not open the planner.");

        var planner = root.GetProperty("planner");
        _session = root.GetProperty("session").GetString() ?? throw new InvalidOperationException("The viewer session was missing.");
        return new RedeemResult(
            planner.GetProperty("title").GetString() ?? "",
            planner.GetProperty("subject").GetString() ?? "",
            planner.GetProperty("class").GetString() ?? "",
            planner.GetProperty("version").GetInt32());
    }

    public async Task<PlannerPage> GetPageAsync(int page)
    {
        using var response = await SendAsync(HttpMethod.Get, "page&number=" + page);
        response.EnsureSuccessStatusCode();
        if (response.Content.Headers.ContentType?.MediaType != "image/jpeg"
            || !response.Headers.TryGetValues("X-Page-Count", out var values))
            throw new InvalidOperationException("The server did not return a planner page.");
        using var enumerator = values.GetEnumerator();
        if (!enumerator.MoveNext() || !int.TryParse(enumerator.Current, out int count) || count is < 1 or > 300)
            throw new InvalidOperationException("The server returned an invalid page count.");
        return new PlannerPage(count, await response.Content.ReadAsByteArrayAsync());
    }

    public async Task LogEventAsync(string type, string details)
    {
        try { using var response = await SendAsync(HttpMethod.Post, "event", new() { ["type"] = type, ["details"] = details }); }
        catch (HttpRequestException) { }
        catch (TaskCanceledException) { }
    }

    public async Task<HttpStatusCode> HeartbeatAsync(bool closing)
    {
        using var response = await SendAsync(HttpMethod.Post, "heartbeat", new() { ["closing"] = closing ? "1" : "0" });
        return response.StatusCode;
    }

    public async Task ConfirmRenderedAsync()
    {
        using var response = await SendAsync(HttpMethod.Post, "rendered");
        response.EnsureSuccessStatusCode();
    }

    public void Dispose() => _http.Dispose();
}
