using System;
using System.Diagnostics;
using System.IO;
using System.Reflection;
using System.Windows.Forms;

internal static class SetupLauncher
{
    [STAThread]
    private static int Main()
    {
        string work = Path.Combine(Path.GetTempPath(), "PlannerVaultSetup-" + Guid.NewGuid().ToString("N"));
        string setup = Path.Combine(work, "Setup.exe");
        try
        {
            Directory.CreateDirectory(work);
            using (var payload = Assembly.GetExecutingAssembly().GetManifestResourceStream("PlannerVaultSetup"))
            using (var target = new FileStream(setup, FileMode.CreateNew, FileAccess.Write, FileShare.None))
            {
                if (payload == null) throw new InvalidOperationException("The setup payload is missing.");
                payload.CopyTo(target);
            }
            using (var installer = Process.Start(new ProcessStartInfo
            {
                FileName = setup,
                Arguments = "/SP- /VERYSILENT /NORESTART",
                UseShellExecute = false,
                WorkingDirectory = work
            }))
            {
                installer.WaitForExit();
                return installer.ExitCode;
            }
        }
        catch (Exception)
        {
            MessageBox.Show("PlannerVault setup could not start. Download it again from the school portal.",
                "PlannerVault Setup", MessageBoxButtons.OK, MessageBoxIcon.Error);
            return 1;
        }
        finally
        {
            try { File.Delete(setup); Directory.Delete(work); }
            catch (IOException) { }
            catch (UnauthorizedAccessException) { }
        }
    }
}
