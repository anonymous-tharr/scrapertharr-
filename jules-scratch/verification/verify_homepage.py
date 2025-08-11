import re
from playwright.sync_api import Page, expect

def test_homepage_loads_with_dark_theme(page: Page):
    """
    This test verifies that the homepage loads correctly, applies the new dark theme,
    and displays the 'no content' message since the database is empty.
    """

    # 1. Arrange: Go to the application's homepage.
    # We assume a web server is running and serving files from the root.
    page.goto("http://localhost/index.php")

    # 2. Assert: Check for key elements of the new UI.
    # Check the page title.
    expect(page).to_have_title("Web Perantara - Agregator Konten Multimedia Premium")

    # Check for the main header with the Netflix-style red text.
    header_title = page.get_by_role("heading", name="Web Perantara")
    expect(header_title).to_be_visible()
    expect(header_title).to_have_css("color", "rgb(229, 9, 20)")

    # 3. Assert: Check for the correct initial state.
    # Since the database is empty, the "no content" message should be visible.
    # We locate it by its text.
    no_content_message = page.get_by_text("Tidak ada konten yang ditemukan.")
    expect(no_content_message).to_be_visible()

    # Also check that the loading spinner is NOT visible.
    loading_spinner = page.locator(".spinner")
    expect(loading_spinner).not_to_be_visible()

    # 4. Screenshot: Capture the final result for visual verification.
    page.screenshot(path="jules-scratch/verification/verification.png")
