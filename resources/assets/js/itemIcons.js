// The icon parts of the item form (resources/views/items/scripts.blade.php).
// Icon addresses may come from another site, so they are set as attributes and
// text rather than written into HTML.

/**
 * Show an icon in the form and the preview, and submit it with the form.
 *
 * @param {string} src
 */
export function setAppImage(src) {
  $("#appimage")
    .empty()
    .append(
      $("<img>").attr("src", src),
      $('<input type="hidden" name="icon">').val(src)
    );
  $("#tile-preview .app-icon").attr("src", src);
}

/**
 * List the icons found on a website for the user to pick from.
 *
 * @param {string[]} icons
 */
export function showIconOptions(icons) {
  $("#websiteiconoptions").html(
    '<div class="header"><span>Select Icon</span><span class="selectclose">Close</span></div><div class="results"></div>'
  );
  icons.forEach((icon) => {
    $("#websiteiconoptions .results").append(
      $('<div class="iconbutton">').append(
        $('<img class="selecticon">').attr("src", icon),
        $('<span class="icon-name">').text(icon.split("/").pop())
      )
    );
  });
}
