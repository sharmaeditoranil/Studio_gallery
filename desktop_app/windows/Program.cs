// Studio Gallery for Windows. Shows the studio part of the website in its own window, so a change on the website shows here at once.
// Uses WebView2, the web engine that Windows 10 and 11 already have. The installer adds it if it is missing.
using System;
using System.Diagnostics;
using System.Drawing;
using System.IO;
using System.Linq;
using System.Runtime.InteropServices;
using System.Threading;
using System.Threading.Tasks;
using System.Windows.Forms;
using Microsoft.Web.WebView2.Core;
using Microsoft.Web.WebView2.WinForms;

namespace StudioGallery {
    static class Program {
        public const string Site = "https://studiogallery.in", Title = "Studio Gallery";
        static readonly string[] Hosts = { "studiogallery.in", "www.studiogallery.in", "studiogallery.aiphotoflow.in" };
        public static CoreWebView2Environment Env;
        public static bool Ours(string u) => Uri.TryCreate(u, UriKind.Absolute, out var x) && x.Scheme == "https" && Hosts.Contains(x.Host);
        public static void Outside(string u) {
            if (Uri.TryCreate(u, UriKind.Absolute, out var x) && new[] { "https", "http", "mailto", "tel", "whatsapp" }.Contains(x.Scheme)) try { Process.Start(new ProcessStartInfo(x.AbsoluteUri) { UseShellExecute = true }); } catch { }
        }
        [DllImport("user32.dll")] static extern bool SetForegroundWindow(IntPtr h);
        [DllImport("user32.dll")] static extern bool ShowWindow(IntPtr h, int n);
        [DllImport("user32.dll")] static extern bool IsIconic(IntPtr h);

        [STAThread] static void Main() {
            using (new Mutex(true, "StudioGalleryDesktop", out var first)) {
                if (!first) {   // already open: bring it to the front
                    var me = Process.GetCurrentProcess(); var other = Process.GetProcessesByName(me.ProcessName).FirstOrDefault(p => p.Id != me.Id && p.MainWindowHandle != IntPtr.Zero);
                    if (other != null) { if (IsIconic(other.MainWindowHandle)) ShowWindow(other.MainWindowHandle, 9); SetForegroundWindow(other.MainWindowHandle); }
                    return;
                }
                Application.EnableVisualStyles(); Application.SetCompatibleTextRenderingDefault(false);
                Application.Run(new Window(true));
            }
        }
    }

    class Window : Form {
        readonly WebView2 web = new WebView2 { Dock = DockStyle.Fill, DefaultBackgroundColor = Color.FromArgb(28, 3, 14) };
        readonly bool main; bool closing, asking; string failed; FormWindowState before; FormBorderStyle border;

        public Window(bool first) {
            main = first; Text = Program.Title; BackColor = Color.FromArgb(28, 3, 14); AutoScaleMode = AutoScaleMode.Dpi; Icon = Icon.ExtractAssociatedIcon(Application.ExecutablePath);
            var a = Screen.FromPoint(Cursor.Position).WorkingArea; float k = DeviceDpi / 96f;
            Size = new Size(Math.Min(a.Width, (int)(1360 * k)), Math.Min(a.Height, (int)(900 * k))); MinimumSize = new Size((int)(440 * k), (int)(560 * k)); StartPosition = FormStartPosition.CenterScreen;
            if (main && a.Width <= 1440 * k) WindowState = FormWindowState.Maximized;
            Controls.Add(web); FormClosing += Closing_;
            if (main) Load += async (s, e) => { if (await Ready()) web.CoreWebView2.Navigate(Program.Site + "/app"); };
        }

        public async Task<bool> Ready() {
            try {
                if (Program.Env == null) {
                    var dir = Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData), "Studio Gallery");
                    // uploads go on while the window is behind others or small
                    Program.Env = await CoreWebView2Environment.CreateAsync(null, dir, new CoreWebView2EnvironmentOptions("--disable-backgrounding-occluded-windows --disable-renderer-backgrounding --disable-background-timer-throttling"
                        #if CHECK
                        + " --remote-debugging-port=9222"   // only in the build that check.mjs looks into, never in the installer
                        #endif
                    ));
                }
                await web.EnsureCoreWebView2Async(Program.Env);
            } catch (Exception e) {
                var no = e is WebView2RuntimeNotFoundException;
                if (MessageBox.Show(no ? "Studio Gallery needs Microsoft Edge WebView2. It is free. Open the download page of Microsoft?" : "Studio Gallery could not start.\n\n" + e.Message, Program.Title, no ? MessageBoxButtons.YesNo : MessageBoxButtons.OK) == DialogResult.Yes) Program.Outside("https://go.microsoft.com/fwlink/p/?LinkId=2124703");
                closing = true; Close(); return false;
            }
            var w = web.CoreWebView2; w.Settings.UserAgent += " StudioGalleryDesktop/1.0"; w.Settings.IsStatusBarEnabled = false; w.Settings.IsPasswordAutosaveEnabled = true;
            #if !DEBUG
            w.Settings.AreDevToolsEnabled = false;
            #endif
            w.DocumentTitleChanged += (s, e) => Text = string.IsNullOrWhiteSpace(w.DocumentTitle) || w.DocumentTitle.StartsWith("about:") || w.DocumentTitle.StartsWith("data:") ? Program.Title : w.DocumentTitle;
            w.NavigationStarting += (s, e) => {   // other websites open in the normal browser; a small window may show a payment page
                if (Program.Ours(e.Uri) || e.Uri.StartsWith("about:") || e.Uri.StartsWith("data:") || e.Uri.StartsWith("blob:") || (!main && e.Uri.StartsWith("https:"))) return;
                e.Cancel = true; Program.Outside(e.Uri);
            };
            w.LaunchingExternalUriScheme += (s, e) => { e.Cancel = true; Program.Outside(e.Uri); };
            w.NewWindowRequested += async (s, e) => {
                if (!Program.Ours(e.Uri) && !e.Uri.StartsWith("about:") && e.Uri != "") { e.Handled = true; Program.Outside(e.Uri); return; }
                var d = e.GetDeferral(); var n = new Window(false); n.Show();
                if (await n.Ready()) e.NewWindow = n.web.CoreWebView2;
                e.Handled = true; d.Complete();
            };
            w.WindowCloseRequested += (s, e) => { closing = true; Close(); };
            w.NavigationCompleted += (s, e) => {
                if (e.IsSuccess || e.WebErrorStatus == CoreWebView2WebErrorStatus.OperationCanceled || e.WebErrorStatus == CoreWebView2WebErrorStatus.ConnectionAborted || e.HttpStatusCode > 0) return;
                failed = Program.Ours(w.Source) ? w.Source : Program.Site + "/app";
                w.NavigateToString("<title>Studio Gallery</title><style>body{margin:0;height:100vh;display:grid;place-items:center;text-align:center;background:#1c030e;color:#fff;font:17px/1.6 'Segoe UI',sans-serif}h1{font-size:34px;margin:0 0 8px}a{display:inline-block;margin-top:24px;background:#ffb21a;color:#1c030e;font-weight:600;text-decoration:none;padding:13px 30px;border-radius:99px}</style><div><h1>No internet</h1>Please check your connection. Your photos are safe online.<br><a href=\"" + System.Net.WebUtility.HtmlEncode(failed) + "\">Try again</a></div>");
            };
            w.ProcessFailed += (s, e) => { if (e.ProcessFailedKind == CoreWebView2ProcessFailedKind.RenderProcessExited) BeginInvoke((Action)(() => w.Reload())); };
            w.ContainsFullScreenElementChanged += (s, e) => {
                if (w.ContainsFullScreenElement) { before = WindowState; border = FormBorderStyle; WindowState = FormWindowState.Normal; FormBorderStyle = FormBorderStyle.None; WindowState = FormWindowState.Maximized; }
                else { FormBorderStyle = border; WindowState = before; }
            };
            return true;
        }

        // Closing while photos are still uploading asks first
        async void Closing_(object s, FormClosingEventArgs e) {
            if (closing || web.CoreWebView2 == null || e.CloseReason == CloseReason.WindowsShutDown) return;
            e.Cancel = true; if (asking) return; asking = true;
            string busy = "false"; try { var t = web.CoreWebView2.ExecuteScriptAsync("!!window.onbeforeunload"); if (await Task.WhenAny(t, Task.Delay(1500)) == t) busy = t.Result; } catch { }
            asking = false;
            if (busy == "true" && MessageBox.Show(this, "Uploads are still running. If you close now, the rest is not uploaded.\n\nClose anyway?", Program.Title, MessageBoxButtons.YesNo, MessageBoxIcon.Warning, MessageBoxDefaultButton.Button2) != DialogResult.Yes) return;
            closing = true; Close();
        }
    }
}
